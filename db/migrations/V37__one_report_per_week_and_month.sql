-- one weekly report per intern per week and one journal per intern per month.
-- the app already checks this; the keys stop a double click or two tabs from saving two rows
ALTER TABLE weeklyreports ADD UNIQUE KEY weeklyreports_intern_week (internid, weeknumber);
ALTER TABLE journals ADD UNIQUE KEY journals_intern_month (internid, monthnumber);
