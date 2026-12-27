-- Run after tmth_db.sql. Assign active campaigns in Admin > Campaigns.
-- Existing categories, including inactive ones, are left unchanged.
INSERT INTO categories (name, description, parent_id, status)
SELECT funds.name, funds.description, NULL, 'active'
FROM (
    SELECT 'Regular Donation Fund' AS name, 'Give once and return whenever you wish to support ongoing work.' AS description
    UNION ALL SELECT 'Sadaqah Jariyah Fund', 'Support projects that continue to benefit communities over time.'
    UNION ALL SELECT 'Winter Appeal', 'Provide blankets and warm clothing for families facing cold weather.'
    UNION ALL SELECT 'Mosques and Islamic Centres', 'Help communities build and maintain places of worship and learning.'
    UNION ALL SELECT 'Zakat Fund', 'Browse campaigns designated for Zakat by the organisers.'
    UNION ALL SELECT 'Skill Development', 'Help people learn practical skills for work.'
    UNION ALL SELECT 'General Fund', 'Support a range of community needs.'
    UNION ALL SELECT 'Emergency Relief', 'Help households affected by floods, fires and other disasters.'
    UNION ALL SELECT 'Student Scholarships', 'Help students cover tuition, supplies and accommodation.'
    UNION ALL SELECT 'Self-Reliance Fund', 'Help families earn an income through tools and small businesses.'
    UNION ALL SELECT 'Tree Plantation Fund', 'Help communities plant and care for trees.'
    UNION ALL SELECT 'Iftar Fund', 'Provide food for families breaking their fast during Ramadan.'
    UNION ALL SELECT 'Qurbani for All', 'Help distribute Qurbani meat to families during Eid al-Adha.'
) AS funds
WHERE NOT EXISTS (SELECT 1 FROM categories c WHERE c.name = funds.name);
