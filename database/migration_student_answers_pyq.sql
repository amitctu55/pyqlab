-- Allow student_answers.question_id to reference either questions.id or pyq_questions.id
ALTER TABLE student_answers DROP FOREIGN KEY fk_sa_question;
