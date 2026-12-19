-- Allow student_bookmarks and bookmarks to reference either questions.id or pyq_questions.id
ALTER TABLE student_bookmarks DROP FOREIGN KEY fk_sb_question;
ALTER TABLE bookmarks DROP FOREIGN KEY fk_bm_question;
