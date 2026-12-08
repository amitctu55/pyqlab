-- Composite Index Optimization for 10,000+ Sub-Course Pricing & Pass Plans
USE `pyq_ai`;

ALTER TABLE `sub_course_pricing`
  ADD INDEX `idx_scp_perf` (`exam_category`, `is_active`, `sub_course_name`),
  ADD INDEX `idx_scp_name` (`sub_course_name`);

ALTER TABLE `pass_plans`
  ADD INDEX `idx_pp_active_sort` (`is_active`, `sort_order`);
