-- columns from the 2023 app that nothing reads or writes
ALTER TABLE interns DROP COLUMN totalhours, DROP COLUMN worktype, DROP COLUMN image;
ALTER TABLE advisers DROP COLUMN image;
ALTER TABLE company DROP COLUMN companytype;
