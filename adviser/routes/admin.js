const express = require('express');
const {
    fetchAdviser, fetchAdvisersByDepartment, insertAdviser, fetchDepartmentOverview, fetchDepartmentName,
    fetchDepartmentAdviser, fetchMovableInterns, moveInterns,
} = require('../db');
const { requireRole } = require('../middleware/auth');
const { audit } = require('../lib/audit');  

const router = express.Router();

router.get('/admin', requireRole('dept_head'), async (req, res, next) => {
    try {
        const head = await fetchAdviser(req.session.adviserID);
        const advisers = await fetchDepartmentOverview(head.departmentid);
        const total = key => advisers.reduce((sum, adviser) => sum + adviser[key], 0);
        res.render('pages/admin-overview', {
            title: 'Overview',
            department: await fetchDepartmentName(head.departmentid),
            advisers,
            totals: { choosing: total('choosing'), waiting: total('waiting'), deployed: total('deployed'), finished: total('finished'), toReview: total('toReview') },
        });
    } catch (error) {
        next(error);
    }
});

router.get("/admin/advisers", requireRole('dept_head'), async (req, res, next) => {
    try{
        const adviser = await fetchAdviser(req.session.adviserID);
        const advisers = await fetchAdvisersByDepartment(adviser.departmentid);
        res.render('ojt-admin/views/advisers', { title: 'Advisers', advisers });
    } catch (error) {
        next(error);
    }
});

function showAddForm(res, status, values, errors) {
    res.status(status).render('ojt-admin/views/adviser-new', { title: 'Add adviser', values, errors });
}

router.get('/admin/advisers/new', requireRole('dept_head'), (req, res) => {
    showAddForm(res, 200, {}, {});
});

router.post('/admin/advisers', requireRole('dept_head'), async (req, res, next) => {
    const name = typeof req.body.name === 'string' ? req.body.name.trim() : '';
    const email = typeof req.body.email === 'string' ? req.body.email.trim() : '';
    const errors = {};
    if (!name) {
        errors.name = 'Enter their full name.';
    }
    if (!email.includes('@')) {
        errors.email = 'Enter an email address, like name@slu.edu.ph.';
    }
    if (Object.keys(errors).length > 0) {
        return showAddForm(res, 400, { name, email }, errors);
    }

    try {
        const adviser = await fetchAdviser(req.session.adviserID);
        await insertAdviser(name, email, null, adviser.departmentid);
        await audit(req, 'adviser_added', email);
        req.flash('success', `${name} added. They can now sign in with their SLU account.`);
        res.redirect('/adviser/admin/advisers');
    } catch (error) {
        if (error.code === 'ER_DUP_ENTRY') {
            return showAddForm(res, 400, { name, email }, { email: 'That email is already used by another account.' });
        }
        next(error);
    }
});

async function showMovePage(req, res, next, status, values, errors) {
    const head = await fetchAdviser(req.session.adviserID);
    const from = await fetchDepartmentAdviser(req.params.adviserId, head.departmentid);
    if (!from) {
        return next();
    }
    const advisers = await fetchDepartmentOverview(head.departmentid);
    res.status(status).render('pages/admin-move-interns', {
        title: 'Move interns',
        from,
        interns: await fetchMovableInterns(from.adviserID),
        targets: advisers.filter(adviser => adviser.adviserID !== from.adviserID),
        values,
        errors,
    });
}

router.get('/admin/advisers/:adviserId/move', requireRole('dept_head'), async (req, res, next) => {
    try {
        await showMovePage(req, res, next, 200, { internIds: [], toAdviser: '' }, {});
    } catch (error) {
        next(error);
    }
});

router.post('/admin/advisers/:adviserId/move', requireRole('dept_head'), async (req, res, next) => {
    const internIds = [].concat(req.body.internIds || []).filter(id => /^\d+$/.test(id));
    const toAdviser = typeof req.body.toAdviser === 'string' ? req.body.toAdviser : '';
    const values = { internIds, toAdviser };
    try {
        const head = await fetchAdviser(req.session.adviserID);
        const from = await fetchDepartmentAdviser(req.params.adviserId, head.departmentid);
        if (!from) {
            return next();
        }
        const to = /^\d+$/.test(toAdviser) ? await fetchDepartmentAdviser(toAdviser, head.departmentid) : null;
        const errors = {};
        if (internIds.length === 0) {
            errors.internIds = 'Select at least one intern.';
        }
        if (!to || to.adviserID === from.adviserID) {
            errors.toAdviser = 'Choose the adviser who takes over these interns.';
        }
        if (Object.keys(errors).length > 0) {
            return await showMovePage(req, res, next, 400, values, errors);
        }

        const moved = await moveInterns(internIds.map(Number), from.adviserID, to.adviserID);
        await audit(req, 'interns_moved', `${moved} from adviser ${from.adviserID} to ${to.adviserID}`);
        req.flash('success', `Moved ${moved} ${moved === 1 ? 'intern' : 'interns'} to ${to.adviserName}.`);
        res.redirect('/adviser/admin');
    } catch (error) {
        next(error);
    }
});

module.exports = router;
