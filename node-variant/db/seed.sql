-- Demo data for the Node variant: the same five users (ids 1 to 5) and 37 tasks (ids 1 to 37) as the PHP seed
-- (backend/src/Database/Seed/DemoData.php). Due dates and timestamps are offsets from the day this runs, so the
-- overdue / today / this week filters are populated whenever the stack starts. Runs once on an empty database
-- and is safe to re-run: existing ids are skipped.
--
-- The password hashes are placeholders. This service never signs anyone in; log in on the PHP API (port 8080)
-- and use that token here.

INSERT INTO users (id, role_id, name, email, password_hash, is_active, created_at)
OVERRIDING SYSTEM VALUE VALUES
  (1, 1, 'Admin User',   'admin@example.com',  'not-a-login-hash', true,  now() - interval '30 days'),
  (2, 2, 'Demo User',    'user@example.com',   'not-a-login-hash', true,  now() - interval '30 days'),
  (3, 2, 'Jane Doe',     'jane@example.com',   'not-a-login-hash', true,  now() - interval '30 days'),
  (4, 2, 'Sam Patel',    'sam@example.com',    'not-a-login-hash', true,  now() - interval '30 days'),
  (5, 2, 'Taylor Quinn', 'taylor@example.com', 'not-a-login-hash', false, now() - interval '30 days')
ON CONFLICT DO NOTHING;

INSERT INTO tasks (id, user_id, title, description, status, priority, category, due_date, completed_at, created_at)
OVERRIDING SYSTEM VALUE VALUES
  (1, 1, 'Review Q4 infrastructure budget', NULL, 'in-progress', 'high', 'finance', CURRENT_DATE + 3, NULL, now() - interval '6 days'),
  (2, 1, 'Rotate production API keys', 'Keys older than 90 days: payments, mail, storage.', 'todo', 'urgent', 'work', CURRENT_DATE - 2, NULL, now() - interval '12 days'),
  (3, 1, 'Draft onboarding guide for new hires', NULL, 'todo', 'medium', 'work', CURRENT_DATE + 12, NULL, now() - interval '4 days'),
  (4, 1, 'Approve pending access requests', NULL, 'done', 'medium', 'work', CURRENT_DATE - 4, now() - interval '5 days', now() - interval '9 days'),
  (5, 1, 'Book offsite venue', NULL, 'todo', 'low', 'work', NULL, NULL, now() - interval '15 days'),
  (6, 1, 'Schedule quarterly security audit', NULL, 'in-progress', 'high', 'work', CURRENT_DATE + 6, NULL, now() - interval '8 days'),
  (7, 2, 'Finish React course module 5', NULL, 'in-progress', 'medium', 'study', CURRENT_DATE + 4, NULL, now() - interval '7 days'),
  (8, 2, 'Pay electricity bill', 'Due at the end of the day, pay from the savings account.', 'todo', 'urgent', 'finance', CURRENT_DATE + 0, NULL, now() - interval '3 days'),
  (9, 2, 'Buy groceries for the week', 'Milk, eggs, rice, spinach, coffee.
Check the pantry first.', 'todo', 'medium', 'home', CURRENT_DATE + 1, NULL, now() - interval '1 days'),
  (10, 2, 'Book dentist appointment', NULL, 'todo', 'low', 'health', CURRENT_DATE + 10, NULL, now() - interval '10 days'),
  (11, 2, 'Renew car insurance', NULL, 'todo', 'high', 'finance', CURRENT_DATE - 3, NULL, now() - interval '20 days'),
  (12, 2, 'Go for a 5 km run', NULL, 'done', 'low', 'health', NULL, now() - interval '1 days', now() - interval '6 days'),
  (13, 2, 'Reply to landlord about lease renewal', NULL, 'done', 'high', 'personal', CURRENT_DATE - 1, now() - interval '2 days', now() - interval '9 days'),
  (14, 2, 'Clean the garage', NULL, 'todo', 'low', 'home', NULL, NULL, now() - interval '25 days'),
  (15, 2, 'Prepare slides for team demo', NULL, 'in-progress', 'high', 'work', CURRENT_DATE + 2, NULL, now() - interval '5 days'),
  (16, 2, 'Submit expense report', NULL, 'done', 'medium', 'work', CURRENT_DATE - 5, now() - interval '3 days', now() - interval '8 days'),
  (17, 2, 'Read chapter 3 of Designing Data-Intensive Applications', NULL, 'in-progress', 'low', 'study', CURRENT_DATE + 14, NULL, now() - interval '11 days'),
  (18, 2, 'Call mom', NULL, 'done', 'medium', 'personal', CURRENT_DATE + 0, now() - interval '0 days', now() - interval '2 days'),
  (19, 2, 'Fix leaking kitchen tap', NULL, 'todo', 'medium', 'home', CURRENT_DATE - 1, NULL, now() - interval '4 days'),
  (20, 3, 'Prepare Q4 board deck', NULL, 'in-progress', 'high', 'work', CURRENT_DATE + 5, NULL, now() - interval '7 days'),
  (21, 3, 'Renew passport', NULL, 'todo', 'medium', 'personal', NULL, NULL, now() - interval '13 days'),
  (22, 3, 'Plan weekend trip to Lonavala', NULL, 'todo', 'low', 'personal', CURRENT_DATE + 9, NULL, now() - interval '5 days'),
  (23, 3, 'Finish thesis literature review', NULL, 'in-progress', 'urgent', 'study', CURRENT_DATE + 2, NULL, now() - interval '14 days'),
  (24, 3, 'Register for yoga class', NULL, 'done', 'low', 'health', NULL, now() - interval '4 days', now() - interval '10 days'),
  (25, 3, 'File income tax return', NULL, 'todo', 'urgent', 'finance', CURRENT_DATE - 6, NULL, now() - interval '18 days'),
  (26, 3, 'Write unit tests for the payment module', NULL, 'in-progress', 'high', 'work', CURRENT_DATE + 1, NULL, now() - interval '6 days'),
  (27, 3, 'Organise the bookshelf', NULL, 'todo', 'low', 'home', NULL, NULL, now() - interval '21 days'),
  (28, 3, 'Send birthday gift to Anita', NULL, 'done', 'medium', 'personal', CURRENT_DATE - 7, now() - interval '6 days', now() - interval '12 days'),
  (29, 3, 'Review pull request 482', NULL, 'done', 'medium', 'work', CURRENT_DATE + 0, now() - interval '1 days', now() - interval '3 days'),
  (30, 3, 'Update LinkedIn profile', NULL, 'todo', 'low', 'other', CURRENT_DATE + 20, NULL, now() - interval '9 days'),
  (31, 4, 'Set up CI pipeline for the mobile app', NULL, 'in-progress', 'high', 'work', CURRENT_DATE + 7, NULL, now() - interval '6 days'),
  (32, 4, 'Order a replacement laptop charger', NULL, 'todo', 'medium', 'other', CURRENT_DATE + 0, NULL, now() - interval '2 days'),
  (33, 4, 'Water the plants', NULL, 'done', 'low', 'home', NULL, now() - interval '0 days', now() - interval '4 days'),
  (34, 4, 'Practice for the system design interview', NULL, 'todo', 'high', 'study', CURRENT_DATE + 11, NULL, now() - interval '8 days'),
  (35, 4, 'Pay credit card bill', NULL, 'done', 'high', 'finance', CURRENT_DATE - 2, now() - interval '2 days', now() - interval '7 days'),
  (36, 5, 'Hand over project documentation', NULL, 'done', 'medium', 'work', CURRENT_DATE - 10, now() - interval '13 days', now() - interval '20 days'),
  (37, 5, 'Return office equipment', NULL, 'todo', 'low', 'other', CURRENT_DATE - 9, NULL, now() - interval '22 days')
ON CONFLICT DO NOTHING;

-- Explicit ids do not advance the identity sequences, so move them past the seeded rows.
SELECT setval(pg_get_serial_sequence('users', 'id'), (SELECT max(id) FROM users));
SELECT setval(pg_get_serial_sequence('tasks', 'id'), (SELECT max(id) FROM tasks));
