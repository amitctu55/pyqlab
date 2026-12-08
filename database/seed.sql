-- Humanities PYQ Exam Platform - Seed Data
USE `pyq_ai`;

-- 1. Default System Roles
INSERT INTO `roles` (`id`, `name`, `slug`, `description`, `is_system`) VALUES
(1, 'Super Admin', 'super_admin', 'Unrestricted access to all modules, RBAC, settings, and publishing.', 1),
(2, 'Sub-Admin / Exam Manager', 'sub_admin', 'Manages exam categories, test schedules, bundles, and student reports.', 1),
(3, 'Subject Matter Expert (SME)', 'sme', 'Creates and edits bilingual PYQ drafts and detailed explanations.', 1),
(4, 'Content Reviewer / Moderator', 'moderator', 'Reviews draft questions, verifies PYQ tags, and publishes tests.', 1),
(5, 'Support Executive', 'support', 'Views student profiles, resolves disputes, and resets attempt locks.', 1),
(6, 'Student', 'student', 'Attempts PYQ tests, views solutions, bookmarks, and tracks analytics.', 1)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 2. Granular Permissions
INSERT INTO `permissions` (`module`, `action`, `slug`, `description`) VALUES
('dashboard', 'view', 'dashboard.view', 'View admin dashboard metrics'),
('rbac', 'view', 'rbac.view', 'View roles, permissions, and staff'),
('rbac', 'create', 'rbac.create', 'Create custom roles and staff accounts'),
('rbac', 'edit', 'rbac.edit', 'Modify role permissions and user status'),
('rbac', 'delete', 'rbac.delete', 'Delete custom roles or staff'),
('taxonomy', 'view', 'taxonomy.view', 'View exams, stages, subjects, and topics'),
('taxonomy', 'create', 'taxonomy.create', 'Create exams, subjects, and topics'),
('taxonomy', 'edit', 'taxonomy.edit', 'Edit taxonomy hierarchy'),
('taxonomy', 'delete', 'taxonomy.delete', 'Delete taxonomy items'),
('questions', 'view', 'questions.view', 'View PYQ question bank'),
('questions', 'create', 'questions.create', 'Create and bulk import PYQ drafts'),
('questions', 'edit', 'questions.edit', 'Edit PYQ questions and translations'),
('questions', 'delete', 'questions.delete', 'Delete PYQ questions'),
('questions', 'publish', 'questions.publish', 'Approve and publish PYQ questions'),
('tests', 'view', 'tests.view', 'View test series and papers'),
('tests', 'create', 'tests.create', 'Build new year-wise or topic-wise tests'),
('tests', 'edit', 'tests.edit', 'Edit test configurations'),
('tests', 'delete', 'tests.delete', 'Delete tests'),
('tests', 'publish', 'tests.publish', 'Publish tests live to students'),
('reports', 'view', 'reports.view', 'View student question dispute queue'),
('reports', 'edit', 'reports.edit', 'Resolve or dismiss question disputes'),
('analytics', 'view', 'analytics.view', 'View student and question accuracy reports'),
('analytics', 'export', 'analytics.export', 'Export results to CSV/PDF'),
('cms', 'view', 'cms.view', 'View landing page CMS settings'),
('cms', 'edit', 'cms.edit', 'Edit landing page banners and announcements'),
('audit', 'view', 'audit.view', 'View system audit logs'),
('student_portal', 'view', 'student_portal.view', 'Access student dashboard, CBT tests, and solutions')
ON DUPLICATE KEY UPDATE `description` = VALUES(`description`);

-- 3. Role-Permission Assignments
-- Super Admin gets all permissions
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 1, `id` FROM `permissions`;

-- Sub-Admin: taxonomy, tests, analytics, reports, questions.view, dashboard.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 2, `id` FROM `permissions`
WHERE `slug` IN (
  'dashboard.view', 'taxonomy.view', 'taxonomy.create', 'taxonomy.edit',
  'questions.view', 'tests.view', 'tests.create', 'tests.edit', 'tests.publish',
  'analytics.view', 'analytics.export', 'reports.view', 'reports.edit'
);

-- SME: dashboard.view, taxonomy.view, questions.view/create/edit
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 3, `id` FROM `permissions`
WHERE `slug` IN ('dashboard.view', 'taxonomy.view', 'questions.view', 'questions.create', 'questions.edit');

-- Moderator: dashboard.view, taxonomy.view, questions.*, tests.view/publish, reports.*
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 4, `id` FROM `permissions`
WHERE `slug` IN (
  'dashboard.view', 'taxonomy.view', 'questions.view', 'questions.edit', 'questions.publish',
  'tests.view', 'tests.publish', 'reports.view', 'reports.edit'
);

-- Support Executive: dashboard.view, reports.view/edit, analytics.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 5, `id` FROM `permissions`
WHERE `slug` IN ('dashboard.view', 'reports.view', 'reports.edit', 'analytics.view');

-- Student: student_portal.view
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT 6, `id` FROM `permissions`
WHERE `slug` IN ('student_portal.view');

-- 4. Exams & Stages
INSERT INTO `exams` (`id`, `name`, `code`, `description`, `year_range`, `default_negative_ratio`, `sort_order`) VALUES
(1, 'UPSC Civil Services', 'UPSC', 'Union Public Service Commission CSE Prelims & Humanities Optionals', '2011-2025', 0.333, 1),
(2, 'UPPSC PCS', 'UPPSC', 'Uttar Pradesh Public Service Commission Combined State / Upper Subordinate', '2012-2025', 0.333, 2),
(3, 'BPSC CCE', 'BPSC', 'Bihar Public Service Commission Combined Competitive Examination', '2011-2025', 0.333, 3),
(4, 'UGC NET / JRF', 'UGC_NET', 'National Testing Agency UGC NET Paper 1 & Humanities Paper 2', '2012-2025', 0.000, 4)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

INSERT INTO `exam_stages` (`id`, `exam_id`, `name`, `slug`, `sort_order`) VALUES
(1, 1, 'Prelims GS Paper I', 'upsc-prelims-gs', 1),
(2, 1, 'Optional Paper', 'upsc-optional', 2),
(3, 2, 'Prelims GS Paper I', 'uppsc-prelims-gs', 1),
(4, 3, 'Prelims Combined', 'bpsc-prelims', 1),
(5, 4, 'Paper 1 (General)', 'ugc-paper-1', 1),
(6, 4, 'Paper 2 (Subject)', 'ugc-paper-2', 2)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 5. Humanities Subjects
INSERT INTO `subjects` (`id`, `name`, `name_hi`, `slug`, `icon`) VALUES
(1, 'History', 'इतिहास', 'history', 'landmark'),
(2, 'Political Science & IR', 'राजनीति विज्ञान एवं अंतरराष्ट्रीय संबंध', 'polity-ir', 'scale'),
(3, 'Sociology', 'समाजशास्त्र', 'sociology', 'users'),
(4, 'Geography', 'भूगोल', 'geography', 'globe'),
(5, 'Philosophy', 'दर्शनशास्त्र', 'philosophy', 'compass'),
(6, 'Economics', 'अर्थशास्त्र', 'economics', 'trending-up'),
(7, 'Public Administration', 'लोक प्रशासन', 'pub-admin', 'building'),
(8, 'Psychology', 'मनोविज्ञान', 'psychology', 'brain'),
(9, 'Hindi / English Literature', 'हिंदी / अंग्रेजी साहित्य', 'literature', 'book-open')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 6. Topics
INSERT INTO `topics` (`id`, `subject_id`, `parent_id`, `name`, `name_hi`, `slug`, `level`) VALUES
(1, 1, NULL, 'Ancient & Medieval India', 'प्राचीन एवं मध्यकालीन भारत', 'ancient-medieval-india', 'unit'),
(2, 1, 1, 'Mughal Administration & Culture', 'मुगल प्रशासन एवं संस्कृति', 'mughal-admin', 'topic'),
(3, 1, NULL, 'Modern Indian History', 'आधुनिक भारतीय इतिहास', 'modern-india', 'unit'),
(4, 1, 3, 'Indian National Movement', 'भारतीय राष्ट्रीय आंदोलन', 'national-movement', 'topic'),
(5, 2, NULL, 'Indian Constitution & Governance', 'भारतीय संविधान एवं शासन', 'indian-constitution', 'unit'),
(6, 2, 5, 'Fundamental Rights & DPSP', 'मौलिक अधिकार एवं नीति निदेशक तत्व', 'fr-dpsp', 'topic'),
(7, 2, NULL, 'Political Theory & Thinkers', 'राजनीतिक सिद्धांत एवं विचारक', 'political-theory', 'unit'),
(8, 3, NULL, 'Sociological Thinkers', 'समाजशास्त्रीय विचारक', 'sociological-thinkers', 'unit'),
(9, 4, NULL, 'Indian Physical Geography', 'भारत का भौतिक भूगोल', 'indian-physical-geo', 'unit'),
(10, 5, NULL, 'Indian & Western Epistemology', 'भारतीय एवं पाश्चात्य ज्ञानमीमांसा', 'epistemology', 'unit'),
(11, 6, NULL, 'Macroeconomics & Public Finance', 'समष्टि अर्थशास्त्र एवं लोक वित्त', 'macro-public-finance', 'unit')
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- 7. Authentic Bilingual Humanities PYQs
INSERT INTO `questions`
(`id`, `exam_id`, `stage_id`, `subject_id`, `topic_id`, `exam_year`, `exam_shift`, `question_type`,
 `question_en`, `question_hi`, `options_en`, `options_hi`, `correct_option`,
 `explanation_en`, `explanation_hi`, `difficulty`, `marks`, `negative_marks`, `status`)
VALUES
(1, 1, 1, 1, 2, 2022, 'Set A', 'mcq',
 'With reference to Indian history, consider the following statements about the Zabti system under Akbar:\n1. It was based on the measurement of land and assessment of average produce over ten years.\n2. Raja Todar Mal played a pivotal role in standardizing this Dahsala system.\nWhich of the statements given above is/are correct?',
 'भारतीय इतिहास के संदर्भ में, अकबर के अधीन ज़ब्ती प्रणाली के बारे में निम्नलिखित कथनों पर विचार कीजिए:\n1. यह भूमि की माप और दस वर्षों की औसत उपज के आकलन पर आधारित थी।\n2. राजा टोडरमल ने इस दहसाला प्रणाली को मानकीकृत करने में महत्वपूर्ण भूमिका निभाई।\nउपर्युक्त कथनों में से कौन-सा/से सही है/हैं?',
 '{"A":"1 only","B":"2 only","C":"Both 1 and 2","D":"Neither 1 nor 2"}',
 '{"A":"केवल 1","B":"केवल 2","C":"1 और 2 दोनों","D":"न तो 1, न ही 2"}',
 'C',
 'Akbar introduced the Ain-i-Dahsala (Zabti) system in 1580 CE with the help of Raja Todar Mal. Land was measured using standardized bamboo rods (jarib) and revenue was fixed at one-third of the ten-year average produce.',
 'अकबर ने 1580 ई. में राजा टोडरमल की सहायता से आइन-ए-दहसाला (ज़ब्ती) प्रणाली शुरू की। भूमि की माप मानकीकृत बांस की छड़ियों (जरीब) से की जाती थी और राजस्व दस साल की औसत उपज का एक-तिहाई तय किया जाता था।',
 'medium', 2.00, 0.66, 'published'),

(2, 1, 1, 2, 6, 2023, 'Set A', 'mcq',
 'Which Article of the Constitution of India safeguards one\'s right to marry the person of one\'s choice?',
 'भारत के संविधान का कौन-सा अनुच्छेद किसी व्यक्ति को अपनी पसंद के व्यक्ति से विवाह करने के अधिकार की रक्षा करता है?',
 '{"A":"Article 19","B":"Article 21","C":"Article 25","D":"Article 29"}',
 '{"A":"अनुच्छेद 19","B":"अनुच्छेद 21","C":"अनुच्छेद 25","D":"अनुच्छेद 29"}',
 'B',
 'In Shafin Jahan v. Asokan K.M. (2018), the Supreme Court of India held that the right to marry a person of one\'s choice is an integral part of Article 21 (Right to Life and Personal Liberty).',
 'शफीन जहाँ बनाम अशोकन के.एम. (2018) मामले में भारत के सर्वोच्च न्यायालय ने माना कि अपनी पसंद के व्यक्ति से विवाह करने का अधिकार अनुच्छेद 21 (जीवन और व्यक्तिगत स्वतंत्रता का अधिकार) का अभिन्न अंग है।',
 'easy', 2.00, 0.66, 'published'),

(3, 4, 6, 1, 2, 2024, 'June Shift 1', 'assertion_reason',
 'Given below are two statements: One is labelled as Assertion (A) and the other is labelled as Reason (R).\nAssertion (A): Ashoka\'s Dhamma was not a sectarian religion, but a moral code of conduct for social harmony.\nReason (R): In his Rock Edict XII, Ashoka appeals for tolerance among all religious sects.\nIn the light of the above statements, choose the correct answer:',
 'नीचे दो कथन दिए गए हैं: एक को अभिकथन (A) और दूसरे को कारण (R) कहा गया है।\nअभिकथन (A): अशोक का धम्म कोई सांप्रदायिक धर्म नहीं था, बल्कि सामाजिक सद्भाव के लिए एक नैतिक आचार संहिता थी।\nकारण (R): अपने शिलालेख XII में, अशोक सभी धार्मिक संप्रदायों के बीच सहिष्णुता की अपील करते हैं।\nउपर्युक्त कथनों के आलोक में सही उत्तर चुनें:',
 '{"A":"Both (A) and (R) are true and (R) is the correct explanation of (A)","B":"Both (A) and (R) are true but (R) is NOT the correct explanation of (A)","C":"(A) is true but (R) is false","D":"(A) is false but (R) is true"}',
 '{"A":"(A) और (R) दोनों सत्य हैं और (R), (A) की सही व्याख्या है","B":"(A) और (R) दोनों सत्य हैं लेकिन (R), (A) की सही व्याख्या नहीं है","C":"(A) सत्य है लेकिन (R) असत्य है","D":"(A) असत्य है लेकिन (R) सत्य है"}',
 'A',
 'Major Rock Edict XII explicitly emphasizes religious tolerance (samavaya) and respect for all sects (Brahmins, Shramanas, etc.), proving that Dhamma was an ethical social policy rather than a narrow sectarian creed.',
 'प्रमुख शिलालेख XII स्पष्ट रूप से धार्मिक सहिष्णुता (समवाय) और सभी संप्रदायों के सम्मान पर जोर देता है, जो सिद्ध करता है कि धम्म एक नैतिक सामाजिक नीति थी।',
 'medium', 2.00, 0.00, 'published'),

(4, 4, 6, 2, 7, 2024, 'Dec Shift 2', 'match_following',
 'Match List-I (Political Thinker) with List-II (Key Work):\nList-I:\n(a) John Rawls\n(b) Hannah Arendt\n(c) Antonio Gramsci\n(d) Robert Nozick\n\nList-II:\n(i) Anarchy, State, and Utopia\n(ii) A Theory of Justice\n(iii) The Human Condition\n(iv) Prison Notebooks',
 'सूची-I (राजनीतिक विचारक) को सूची-II (प्रमुख कृति) से सुमेलित कीजिए:\nसूची-I:\n(a) जॉन रॉल्स\n(b) हन्ना आरेंट\n(c) एंटोनियो ग्राम्शी\n(d) रॉबर्ट नोज़िक\n\nसूची-II:\n(i) अनार्की, स्टेट एंड यूटोपिया\n(ii) ए थ्योरी ऑफ जस्टिस\n(iii) द ह्यूमन कंडीशन\n(iv) प्रिज़न नोटबुक्स',
 '{"A":"(a)-(ii), (b)-(iii), (c)-(iv), (d)-(i)","B":"(a)-(i), (b)-(iii), (c)-(iv), (d)-(ii)","C":"(a)-(ii), (b)-(iv), (c)-(iii), (d)-(i)","D":"(a)-(iii), (b)-(ii), (c)-(i), (d)-(iv)"}',
 '{"A":"(a)-(ii), (b)-(iii), (c)-(iv), (d)-(i)","B":"(a)-(i), (b)-(iii), (c)-(iv), (d)-(ii)","C":"(a)-(ii), (b)-(iv), (c)-(iii), (d)-(i)","D":"(a)-(iii), (b)-(ii), (c)-(i), (d)-(iv)"}',
 'A',
 'John Rawls wrote "A Theory of Justice" (1971); Hannah Arendt authored "The Human Condition" (1958); Antonio Gramsci wrote "Prison Notebooks" (1929-1935); Robert Nozick authored "Anarchy, State, and Utopia" (1974).',
 'जॉन रॉल्स ने "ए थ्योरी ऑफ जस्टिस" (1971), हन्ना आरेंट ने "द ह्यूमन कंडीशन" (1958), एंटोनियो ग्राम्शी ने "प्रिज़न नोटबुक्स" और रॉबर्ट नोज़िक ने "अनार्की, स्टेट एंड यूटोपिया" (1974) लिखी।',
 'medium', 2.00, 0.00, 'published'),

(5, 2, 3, 1, 4, 2023, 'Prelims', 'mcq',
 'Who among the following leaders founded the "All India Harijan Sevak Sangh" in 1932?',
 'निम्नलिखित नेताओं में से किसने 1932 में "अखिल भारतीय हरिजन सेवक संघ" की स्थापना की थी?',
 '{"A":"Dr. B.R. Ambedkar","B":"Mahatma Gandhi","C":"Jyotiba Phule","D":"Shri Narayan Guru"}',
 '{"A":"डॉ. बी.आर. अंबेडकर","B":"महात्मा गांधी","C":"ज्योतिबा फुले","D":"श्री नारायण गुरु"}',
 'B',
 'Mahatma Gandhi founded the All India Anti-Untouchability League in September 1932, later renamed Harijan Sevak Sangh, following the Poona Pact.',
 'पूना समझौते के बाद महात्मा गांधी ने सितंबर 1932 में अखिल भारतीय अस्पृश्यता निवारण लीग की स्थापना की, जिसका नाम बाद में हरिजन सेवक संघ रखा गया।',
 'easy', 1.33, 0.44, 'published'),

(6, 3, 4, 1, 4, 2023, '69th BPSC', 'mcq',
 'Who led the 1857 Revolt in Bihar (Jagdishpur) and demonstrated remarkable guerrilla warfare against British forces?',
 'बिहार (जगदीशपुर) में 1857 के विद्रोह का नेतृत्व किसने किया और ब्रिटिश सेना के विरुद्ध उल्लेखनीय गुरिल्ला युद्ध का प्रदर्शन किया?',
 '{"A":"Birsa Munda","B":"Kunwar Singh","C":"Peer Ali","D":"Maulvi Ahmadullah"}',
 '{"A":"बिरसा मुंडा","B":"कुंवर सिंह","C":"पीर अली","D":"मौलवी अहमदुल्लाह"}',
 'B',
 'Babu Kunwar Singh of Jagdishpur (in Shahabad/Bhojpur district, Bihar) led the 1857 uprising in Bihar at the age of 80.',
 'जगदीशपुर (शाहाबाद/भोजपुर जिला, बिहार) के बाबू कुंवर सिंह ने 80 वर्ष की आयु में बिहार में 1857 के विद्रोह का नेतृत्व किया।',
 'easy', 1.00, 0.33, 'published'),

(7, 1, 1, 4, 9, 2021, 'Set B', 'mcq',
 'With reference to the Indus River system, of the following four rivers, three of them pour into one of them which joins the Indus direct. Among the following, which one is such a river that joins the Indus direct?',
 'सिंधु नदी तंत्र के संदर्भ में, निम्नलिखित चार नदियों में से तीन नदियाँ उनमें से एक में मिलती हैं जो सीधे सिंधु में मिलती है। निम्नलिखित में से कौन-सी एक नदी है जो सीधे सिंधु में मिलती है?',
 '{"A":"Chenab","B":"Jhelum","C":"Ravi","D":"Sutlej"}',
 '{"A":"चिनाब","B":"झेलम","C":"रावी","D":"सतलुज"}',
 'D',
 'Jhelum and Ravi join Chenab, and Chenab joins Sutlej (forming Panjnad), which then joins the Indus directly at Mithankot.',
 'झेलम और रावी चिनाब में मिलती हैं, और चिनाब सतलुज (पंजनद) में मिलती है, जो सीधे मिठानकोट में सिंधु नदी से मिलती है।',
 'hard', 2.00, 0.66, 'published'),

(8, 4, 6, 3, 8, 2023, 'Dec Shift 1', 'mcq',
 'Who introduced the concept of "Sociological Imagination" to connect personal troubles with public issues?',
 'व्यक्तिगत समस्याओं को सार्वजनिक मुद्दों से जोड़ने के लिए "समाजशास्त्रीय कल्पना" (Sociological Imagination) की अवधारणा किसने प्रस्तुत की?',
 '{"A":"Max Weber","B":"C. Wright Mills","C":"Emile Durkheim","D":"Talcott Parsons"}',
 '{"A":"मैक्स वेबर","B":"सी. राइट मिल्स","C":"एमाइल दुर्खीम","D":"टैल्कॉट पार्सन्स"}',
 'B',
 'C. Wright Mills coined the term "The Sociological Imagination" in his 1959 book of the same name, emphasizing the intersection of biography and history.',
 'सी. राइट मिल्स ने 1959 में अपनी पुस्तक "द सोशियोलॉजिकल इमेजिनेशन" में यह अवधारणा प्रस्तुत की थी।',
 'easy', 2.00, 0.00, 'published'),

(9, 1, 1, 6, 11, 2022, 'Set C', 'mcq',
 'In India, which one of the following compiles information on industrial disputes, closures, retrenchments and lay-offs in factories employing workers?',
 'भारत में, निम्नलिखित में से कौन श्रमिकों को नियोजित करने वाले कारखानों में औद्योगिक विवादों, बंद होने, छंटनी और कामबंदी की जानकारी संकलित करता है?',
 '{"A":"Central Statistics Office","B":"Department for Promotion of Industry and Internal Trade","C":"Labour Bureau","D":"National Skill Development Corporation"}',
 '{"A":"केंद्रीय सांख्यिकी कार्यालय","B":"उद्योग संवर्धन और आंतरिक व्यापार विभाग","C":"श्रम ब्यूरो","D":"राष्ट्रीय कौशल विकास निगम"}',
 'C',
 'The Labour Bureau, an attached office under the Ministry of Labour and Employment, compiles and publishes statistics on industrial disputes, closures, retrenchments, and lay-offs.',
 'श्रम एवं रोजगार मंत्रालय के अधीन श्रम ब्यूरो औद्योगिक विवादों, बंदी, छंटनी और कामबंदी से संबंधित आंकड़े संकलित करता है।',
 'medium', 2.00, 0.66, 'published'),

(10, 4, 6, 5, 10, 2024, 'June Shift 2', 'mcq',
 'In Nyaya philosophy, which pramana (valid means of knowledge) is defined as knowledge arising from the similarity between a known and an unknown object?',
 'न्याय दर्शन में, किस प्रमाण को किसी ज्ञात और अज्ञात वस्तु के बीच समानता से उत्पन्न ज्ञान के रूप में परिभाषित किया गया है?',
 '{"A":"Pratyaksha (Perception)","B":"Anumana (Inference)","C":"Upamana (Comparison)","D":"Shabda (Testimony)"}',
 '{"A":"प्रत्यक्ष","B":"अनुमान","C":"उपमान","D":"शब्द"}',
 'C',
 'Nyaya recognizes four pramanas: Pratyaksha, Anumana, Upamana (comparison/analogy), and Shabda.',
 'न्याय दर्शन चार प्रमाणों को मान्यता देता है: प्रत्यक्ष, अनुमान, उपमान (समानता आधारित ज्ञान) और शब्द।',
 'medium', 2.00, 0.00, 'published'),

(11, 2, 3, 2, 5, 2024, 'Prelims', 'mcq',
 'Which Constitutional Amendment Act reduced the voting age from 21 years to 18 years in India?',
 'किस संविधान संशोधन अधिनियम ने भारत में मतदान की आयु 21 वर्ष से घटाकर 18 वर्ष कर दी?',
 '{"A":"42nd Amendment Act","B":"44th Amendment Act","C":"61st Amendment Act","D":"73rd Amendment Act"}',
 '{"A":"42वां संशोधन अधिनियम","B":"44वां संशोधन अधिनियम","C":"61वां संशोधन अधिनियम","D":"73वां संशोधन अधिनियम"}',
 'C',
 'The 61st Constitutional Amendment Act, 1988 amended Article 326 to lower the voting age from 21 to 18 years.',
 '61वें संविधान संशोधन अधिनियम, 1988 ने अनुच्छेद 326 में संशोधन कर मतदान की आयु 21 से घटाकर 18 वर्ष कर दी।',
 'easy', 1.33, 0.44, 'published'),

(12, 3, 4, 4, 9, 2024, '70th BPSC', 'mcq',
 'Which river is famously known as the "Sorrow of Bihar" due to its frequent course changes and devastating floods?',
 'अपने बार-बार मार्ग परिवर्तन और विनाशकारी बाढ़ के कारण किस नदी को "बिहार का शोक" कहा जाता है?',
 '{"A":"Gandak","B":"Kosi","C":"Son","D":"Punpun"}',
 '{"A":"गंडक","B":"कोसी","C":"सोन","D":"पुनपुन"}',
 'B',
 'The Kosi River shifts its course frequently in the North Bihar plains, causing severe floods and earning the sobriquet "Sorrow of Bihar".',
 'कोसी नदी उत्तरी बिहार के मैदानों में बार-बार अपना मार्ग बदलती है, जिससे भीषण बाढ़ आती है और इसे "बिहार का शोक" कहा जाता है।',
 'easy', 1.00, 0.33, 'published')
ON DUPLICATE KEY UPDATE `question_en` = VALUES(`question_en`);

-- Add 2 pending_review / draft questions so Moderator Queue has realistic items
INSERT INTO `questions`
(`id`, `exam_id`, `stage_id`, `subject_id`, `topic_id`, `exam_year`, `exam_shift`, `question_type`,
 `question_en`, `question_hi`, `options_en`, `options_hi`, `correct_option`,
 `explanation_en`, `explanation_hi`, `difficulty`, `marks`, `negative_marks`, `status`)
VALUES
(13, 1, 1, 1, 4, 2024, 'Set A', 'mcq',
 'Who among the following was associated as Secretary with Hindu Female School which later came to be known as Bethune Female School?',
 'निम्नलिखित में से कौन हिंदू फीमेल स्कूल से सचिव के रूप में जुड़े थे, जिसे बाद में बेथ्यून फीमेल स्कूल के नाम से जाना गया?',
 '{"A":"Annie Besant","B":"Debendranath Tagore","C":"Ishwar Chandra Vidyasagar","D":"Sarojini Naidu"}',
 '{"A":"एनी बेसेंट","B":"देवेंद्रनाथ टैगोर","C":"ईश्वर चंद्र विद्यासागर","D":"सरोजिनी नायडू"}',
 'C',
 'Ishwar Chandra Vidyasagar served as the first Secretary of the Bethune School (founded 1849 by J.E.D. Bethune).',
 'ईश्वर चंद्र विद्यासागर बेथ्यून स्कूल (1849 में स्थापित) के प्रथम सचिव थे।',
 'medium', 2.00, 0.66, 'pending_review'),

(14, 4, 6, 7, 5, 2023, 'June', 'mcq',
 'Who propounded the "POSDCORB" acronym in Public Administration?',
 'लोक प्रशासन में "POSDCORB" संक्षिप्त नाम किसने प्रतिपादित किया?',
 '{"A":"Herbert Simon","B":"Luther Gulick","C":"F.W. Taylor","D":"Max Weber"}',
 '{"A":"हर्बर्ट साइमन","B":"लूथर गुलिक","C":"एफ.डब्ल्यू. टेलर","D":"मैक्स वेबर"}',
 'B',
 'Luther Gulick and Lyndall Urwick popularized POSDCORB (Planning, Organizing, Staffing, Directing, Coordinating, Reporting, Budgeting) in 1937.',
 'लूथर गुलिक और लिंडाल उरविक ने 1937 में POSDCORB की अवधारणा प्रस्तुत की।',
 'easy', 2.00, 0.00, 'draft')
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

-- 8. Sample Tests
INSERT INTO `tests`
(`id`, `title`, `title_hi`, `slug`, `description`, `test_type`, `exam_id`, `stage_id`, `subject_id`, `exam_year`,
 `duration_minutes`, `total_marks`, `negative_marking_ratio`, `access_type`, `status`)
VALUES
(1, 'UPSC CSE Prelims Humanities Free Demo PYQ Test', 'यूपीएससी सीएसई प्रारंभिक मानविकी निःशुल्क डेमो PYQ टेस्ट', 'upsc-free-demo-pyq',
 'Curated authentic UPSC Prelims PYQs across History, Polity, Geography & Economics with bilingual support and -1/3 negative marking.',
 'mock', 1, 1, NULL, 2024, 15, 8.00, 0.333, 'free', 'published'),

(2, 'UGC NET Humanities Paper 2 PYQ Sampler (Zero Negative)', 'यूजीसी नेट मानविकी पेपर 2 PYQ सैंपलर', 'ugc-net-paper2-sampler',
 'Authentic UGC NET Assertion-Reason, Match-the-Following & Concept PYQs with zero negative marking.',
 'year_wise', 4, 6, NULL, 2024, 20, 8.00, 0.000, 'free', 'published'),

(3, 'UPPSC PCS Prelims History & Polity PYQs', 'यूपीपीएससी पीसीएस प्रारंभिक इतिहास एवं राजव्यवस्था PYQs', 'uppsc-history-polity-pyq',
 'Official UPPSC Prelims PYQs with -1/3 negative marking and bilingual Hindi/English toggle.',
 'topic_wise', 2, 3, 1, 2024, 15, 2.66, 0.333, 'free', 'published'),

(4, 'BPSC CCE Prelims Bihar & Humanities PYQs', 'बीपीएससी सीसीई प्रारंभिक बिहार एवं मानविकी PYQs', 'bpsc-prelims-pyq',
 '69th & 70th BPSC Prelims authentic PYQs with detailed explanations.',
 'year_wise', 3, 4, NULL, 2024, 15, 2.00, 0.333, 'free', 'published')
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

INSERT IGNORE INTO `test_questions` (`test_id`, `question_id`, `sort_order`) VALUES
(1, 1, 1), (1, 2, 2), (1, 7, 3), (1, 9, 4),
(2, 3, 1), (2, 4, 2), (2, 8, 3), (2, 10, 4),
(3, 5, 1), (3, 11, 2),
(4, 6, 1), (4, 12, 2);

-- 9. Sub-Course Pricing, PYQLAB Pass Plans & Test Series
INSERT INTO `sub_course_pricing` (`exam_category`, `sub_course_name`, `selling_price`, `mrp_price`, `is_active`) VALUES
('UPSC', 'CSE', 790.00, 1499.00, 1),
('UPSC', 'CSAT', 499.00, 999.00, 1),
('UPSC', 'CAPF', 499.00, 999.00, 1),
('UPSC', 'NDA', 499.00, 999.00, 1),
('UPSC', 'CDS', 499.00, 999.00, 1),
('UPPSC', 'GS 1', 499.00, 999.00, 1),
('UPPSC', 'CSAT', 499.00, 999.00, 1),
('UPPSC', 'RO/ARO', 499.00, 999.00, 1),
('UPPSC', 'Other', 499.00, 999.00, 1),
('BPSC', 'GS', 499.00, 999.00, 1),
('BPSC', 'Other', 499.00, 999.00, 1),
('UGC NET', 'History', 499.00, 999.00, 1),
('UGC NET', 'Political Science & IR', 499.00, 999.00, 1),
('UGC NET', 'Sociology', 499.00, 999.00, 1),
('UGC NET', 'Geography', 499.00, 999.00, 1),
('UGC NET', 'Philosophy', 499.00, 999.00, 1),
('UGC NET', 'Economics', 499.00, 999.00, 1),
('UGC NET', 'Public Administration', 499.00, 999.00, 1),
('UGC NET', 'Psychology', 499.00, 999.00, 1),
('UGC NET', 'Hindi & English Literature', 499.00, 999.00, 1)
ON DUPLICATE KEY UPDATE `selling_price` = VALUES(`selling_price`);

INSERT INTO `pass_plans` (`id`, `name`, `slug`, `duration_days`, `price_inr`, `mrp_inr`, `badge`, `features_json`, `sort_order`) VALUES
(1, 'Monthly PYQLAB Pass', 'monthly-pass', 30, 299.00, 599.00, 'Starter', '["Unlimited UPSC, UPPSC, BPSC & UGC NET PYQs","Bilingual (EN/HI) CBT Simulator","All-India Rank & Topper Comparison","Smart Re-Attempt Mode"]', 1),
(2, 'Yearly PYQLAB Pass Pro', 'yearly-pass', 365, 999.00, 2499.00, 'Most Popular', '["Everything in Monthly Pass","1,200+ Year-Wise & Topic-Wise Papers","All-India Live PYQ Marathons","Downloadable Solution Notes & Bookmarks"]', 2),
(3, 'Lifetime Humanities Pass', 'lifetime-pass', 3650, 1999.00, 4999.00, 'Best Value', '["Lifetime Access to All Current & Future Exams","2010–2026+ Official Verified PYQ Bank","Priority SME Doubt & Dispute Resolution","Web + Mobile App Sync"]', 3)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `price_inr` = VALUES(`price_inr`);

INSERT INTO `test_series` (`id`, `title`, `slug`, `exam_id`, `subject_id`, `description`, `total_tests_count`, `free_tests_count`) VALUES
(1, 'UPSC CSE Prelims & Optional PYQ Series', 'upsc-cse-pyq-series', 1, 1, '2011–2025 UPSC Prelims GS & History/Polity Optional PYQs with -1/3 marking.', 45, 5),
(2, 'UGC NET Paper 1 & Humanities Paper 2', 'ugc-net-pyq-series', 4, 2, '2012–2025 Shift-Wise NTA UGC NET PYQs with Assertion-Reason & Match-Following.', 60, 6),
(3, 'UPPSC PCS Prelims Humanities PYQs', 'uppsc-pcs-pyq-series', 2, 1, 'Complete UPPSC Upper Subordinate GS & Humanities PYQ drills in EN/HI.', 35, 4),
(4, 'BPSC CCE Prelims & Bihar GK PYQs', 'bpsc-cce-pyq-series', 3, 4, '65th–70th BPSC Prelims authentic papers with detailed bilingual explanations.', 30, 4)
ON DUPLICATE KEY UPDATE `title` = VALUES(`title`);

-- 10. Default CMS Settings
INSERT INTO `cms_settings` (`setting_key`, `setting_value`, `setting_group`) VALUES
('site_name', 'PYQLAB', 'general'),
('hero_headline', 'One Destination for UPSC, UPPSC, BPSC & UGC NET Humanities PYQs', 'hero'),
('hero_subheadline', 'Practice 25,000+ authentic Previous Year Questions with bilingual solutions, All-India Rank, and real exam interface.', 'hero'),
('announcement_banner', 'New: UGC NET June 2025 & UPSC Prelims 2025 Bilingual PYQ Papers Now Live!', 'hero'),
('contact_email', 'support@pyqlab.in', 'footer'),
('website_url', 'https://pyqlab.in', 'footer'),
('contact_phone', '+91 98765 43210', 'footer'),
('razorpay_key_id', 'rzp_test_pyqlab2026', 'payment'),
('razorpay_mode', 'test', 'payment')
ON DUPLICATE KEY UPDATE `setting_value` = VALUES(`setting_value`);

-- 11. Sample Coupons, Orders, Gallery, Achievements, Achievers & FAQs
INSERT INTO `coupons` (`id`, `code`, `discount_type`, `discount_value`, `max_uses`, `expires_at`, `is_active`) VALUES
(1, 'FLAT20', 'percent', 20.00, 500, '2027-12-31', 1),
(2, 'UGC50', 'flat', 50.00, 300, '2027-12-31', 1)
ON DUPLICATE KEY UPDATE `discount_value` = VALUES(`discount_value`);

INSERT INTO `payment_orders` (`id`, `order_uid`, `student_name`, `student_email`, `student_phone`, `item_type`, `item_id`, `item_title`, `coupon_code`, `discount_amount`, `amount_inr`, `payment_method`, `gateway_txn_id`, `status`) VALUES
(1, 'ORD-PYQ-1001', 'Priya Mishra', 'student@pyqlab.in', '9876543215', 'sub_course', 'UPSC::CSE', 'UPSC CSE (2011–2026)', 'FLAT20', 158.00, 632.00, 'UPI', 'pay_Sim908123', 'success'),
(2, 'ORD-PYQ-1002', 'Rohan Verma', 'rohan@example.com', '9811223344', 'pass', '2', 'Yearly PYQLAB Pass Pro', NULL, 0.00, 999.00, 'Card', 'pay_Sim908124', 'success')
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);

INSERT INTO `achievements` (`id`, `stat_number`, `title_en`, `title_hi`, `description`, `icon`, `sort_order`) VALUES
(1, '500+', 'Verified PYQ Papers', '500+ प्रमाणित PYQ पेपर', '2011–2026 authentic papers across UPSC, UPPSC, BPSC & UGC NET.', 'book', 1),
(2, '100%', 'Official Answer Keys', '100% आधिकारिक उत्तर कुंजी', 'Verified against UPSC, NTA, UPPSC & BPSC final keys.', 'check', 2),
(3, '200+', 'JRF & PCS Selections', '200+ जेआरएफ एवं पीसीएस चयन', 'Consistent Humanities toppers from PYQLAB cohorts.', 'award', 3)
ON DUPLICATE KEY UPDATE `title_en` = VALUES(`title_en`);

INSERT INTO `achievers` (`id`, `full_name`, `exam_year`, `rank_badge`, `optional_subject`, `quote_en`, `quote_hi`, `photo_url`, `is_featured`, `sort_order`) VALUES
(1, 'Ankit Tiwari', 'UGC NET JRF 2024', '99.8%ile • JRF', 'History', 'PYQLAB bilingual Assertion-Reason drills helped me crack JRF on my first attempt.', 'PYQLAB के द्विभाषी अभ्यास ने मुझे पहले ही प्रयास में JRF दिलाया।', 'assets/images/favicon.png', 1, 1),
(2, 'Shruti Deshmukh', 'UPSC CSE 2024', 'AIR 42', 'Political Science & IR', 'Practicing 2011–2024 PYQs in real CBT mode transformed my Prelims accuracy.', 'वास्तविक CBT मोड में PYQ अभ्यास ने मेरी सटीकता बदल दी।', 'assets/images/favicon.png', 1, 2),
(3, 'Rohan Kumar', '70th BPSC CCE', 'Rank 18 • SDM', 'Sociology', 'Subject-wise PYQ analytics pinpointed my weak topics within days.', 'विषयवार विश्लेषण ने कुछ ही दिनों में मेरी कमजोरियाँ दूर कर दीं।', 'assets/images/favicon.png', 1, 3)
ON DUPLICATE KEY UPDATE `full_name` = VALUES(`full_name`);

INSERT INTO `gallery_items` (`id`, `title_en`, `title_hi`, `category`, `image_url`, `sort_order`) VALUES
(1, 'UPSC Humanities PYQ Workshop', 'यूपीएससी मानविकी PYQ कार्यशाला', 'Workshops', 'assets/images/pyqlab-logo.png', 1),
(2, 'UGC NET JRF Toppers Felicitation', 'यूजीसी नेट जेआरएफ टॉपर सम्मान', 'Events', 'assets/images/pyqlab-logo.png', 2)
ON DUPLICATE KEY UPDATE `title_en` = VALUES(`title_en`);

INSERT INTO `faqs` (`id`, `question_en`, `question_hi`, `answer_en`, `answer_hi`, `sort_order`) VALUES
(1, 'Is the first test free in every sub-course?', 'क्या प्रत्येक उप-पाठ्यक्रम में पहला टेस्ट निःशुल्क है?', 'Yes! The latest year paper in every UPSC, UPPSC, BPSC, and UGC NET sub-course is completely free to attempt.', 'हाँ! प्रत्येक UPSC, UPPSC, BPSC और UGC NET उप-पाठ्यक्रम में पहला पेपर बिल्कुल निःशुल्क है।', 1),
(2, 'Can I switch between English and Hindi during the exam?', 'क्या मैं परीक्षा के दौरान अंग्रेजी और हिंदी के बीच स्विच कर सकता हूँ?', 'Yes, our CBT exam simulator provides a 1-click EN / हिंदी toggle on every question.', 'हाँ, हमारे CBT सिम्युलेटर में हर प्रश्न पर 1-क्लिक EN / हिंदी टॉगल उपलब्ध है।', 2)
ON DUPLICATE KEY UPDATE `question_en` = VALUES(`question_en`);
