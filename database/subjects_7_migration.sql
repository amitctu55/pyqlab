-- Standardize subjects to the 7 core PYQLAB subjects
-- Safe to run on existing pyq_ai / upchar5510_pyqlab databases

-- 1. Rename existing core subjects cleanly
UPDATE subjects SET name = 'History', name_hi = 'इतिहास', slug = 'history', is_active = 1 WHERE id = 1;
UPDATE subjects SET name = 'Polity', name_hi = 'राजव्यवस्था', slug = 'polity', is_active = 1 WHERE id = 2;
UPDATE subjects SET name = 'Geography', name_hi = 'भूगोल', slug = 'geography', is_active = 1 WHERE id = 4;
UPDATE subjects SET name = 'Economy', name_hi = 'अर्थव्यवस्था', slug = 'economy', is_active = 1 WHERE id = 6;

-- 2. Remap legacy Public Administration (id=7) to Polity (id=2)
UPDATE questions SET subject_id = 2 WHERE subject_id = 7;
UPDATE topics SET subject_id = 2 WHERE subject_id = 7;

-- 3. Deactivate non-core legacy subjects
UPDATE subjects SET is_active = 0 WHERE slug IN ('sociology', 'philosophy', 'pub-admin', 'psychology', 'literature');

-- 4. Insert missing core subjects
INSERT INTO subjects (name, name_hi, slug, is_active)
SELECT 'Science and Technology', 'विज्ञान एवं प्रौद्योगिकी', 'science-and-technology', 1
WHERE NOT EXISTS (SELECT 1 FROM subjects WHERE slug = 'science-and-technology');

INSERT INTO subjects (name, name_hi, slug, is_active)
SELECT 'Environment', 'पर्यावरण एवं पारिस्थितिकी', 'environment', 1
WHERE NOT EXISTS (SELECT 1 FROM subjects WHERE slug = 'environment');

INSERT INTO subjects (name, name_hi, slug, is_active)
SELECT 'Current Affairs', 'समसामयिकी', 'current-affairs', 1
WHERE NOT EXISTS (SELECT 1 FROM subjects WHERE slug = 'current-affairs');
