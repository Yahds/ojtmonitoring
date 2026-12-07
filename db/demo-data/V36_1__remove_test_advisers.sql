-- two leftover test accounts from 2023 ("test, adviser" and "Test reset-count"); no interns or announcements point at them
DELETE FROM advisers WHERE adviserID IN (122, 3197);
