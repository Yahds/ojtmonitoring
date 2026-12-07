-- a dept head turns an adviser off instead of deleting them, so the records of their past interns stay
ALTER TABLE advisers ADD COLUMN deactivated_on DATETIME NULL;
