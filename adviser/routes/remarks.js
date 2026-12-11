const express = require('express');
const { addAdviserMessage, MESSAGE_MAX } = require('../db');
const { requireAdviser } = require('../middleware/auth');

const router = express.Router();

const PAGES = { requirement: 'requirements', week: 'weekly-reports', journal: 'journals' };

// a message in an item's remark thread, without a decision
router.post('/interns/:internId/remarks', requireAdviser, async (req, res, next) => {
    try {
        const { internId } = req.params;
        const { kind } = req.body;
        const page = Object.hasOwn(PAGES, kind) ? PAGES[kind] : 'requirements';
        const backTo = `/adviser/interns/${internId}/${page}`;
        const itemId = Number(req.body.item_id);
        const body = typeof req.body.body === 'string' ? req.body.body.trim() : '';

        if (!body || body.length > MESSAGE_MAX) {
            req.flash('error', `Write your message, up to ${MESSAGE_MAX} characters.`);
            return res.redirect(backTo);
        }
        if (!Object.hasOwn(PAGES, kind) || !Number.isInteger(itemId) || itemId < 1
            || !await addAdviserMessage(kind, internId, itemId, req.session.adviserID, body)) {
            req.flash('error', 'That item was not found, or the intern has not sent it yet.');
            return res.redirect(backTo);
        }
        req.flash('success', 'Message sent.');
        res.redirect(backTo);
    } catch (error) {
        next(error);
    }
});

module.exports = router;
