<article aria-labelledby="referral-letter-title">
    <header>
        <p><strong>True Man True Help · TMTH GP Service</strong></p>
        <h1 id="referral-letter-title">Hospital referral letter / রেফারেল পত্র</h1>
        <p>Referral #<?= (int) $referral['id'] ?> · <?= programEscape($referral['issued_at']) ?></p>
    </header>
    <?php if ($referral['status'] === 'cancelled'): ?>
        <p class="notice error"><strong>Cancelled referral / বাতিল করা হয়েছে</strong></p>
    <?php endif; ?>
    <p><strong>To the receiving team</strong><br>
        <?= programEscape($specialties[$referral['specialty']]) ?><br>
        <?= programEscape($referral['facility_name']) ?>, <?= programEscape($referral['facility_district']) ?>
    </p>
    <p>Please assess the patient named below for the concerns documented in this letter.</p>
    <dl>
        <?php foreach ([
            'Patient / রোগী' => $referral['patient_name'],
            'Priority / অগ্রাধিকার' => $priorities[$referral['priority']],
            'Referral reason / রেফারেলের কারণ' => $referral['reason'],
            'Next steps / করণীয়' => $referral['patient_instructions'],
            'Follow-up / ফলোআপ' => $referral['follow_up_on'],
        ] as $label => $value): ?>
            <dt><?= programEscape($label) ?></dt><dd><?= nl2br(programEscape($value)) ?></dd>
        <?php endforeach; ?>
    </dl>
    <?php if ($referral['patient_logistics']): ?>
        <h2 lang="bn">সঙ্গে যা নেবেন ও কোথায় যোগাযোগ করবেন</h2>
        <p><?= nl2br(programEscape($referral['patient_logistics'])) ?></p>
    <?php endif; ?>
    <?php if ($referral['diagnostic_tests']): ?>
        <h2 lang="bn">পরীক্ষা কোথায় করবেন</h2>
        <dl>
            <?php foreach ([
                'পরীক্ষা' => $referral['diagnostic_tests'],
                'কেন্দ্র ও শাখা' => $referral['diagnostic_centre'],
                'জেলা' => $referral['diagnostic_district'],
                'যাচাই করা মোট খরচ' => $referral['diagnostic_quote_bdt'] === null
                    ? 'কেন্দ্রে ফোন করে মূল্য জেনে নিন' : '৳' . $referral['diagnostic_quote_bdt'],
                'ফোন' => $referral['diagnostic_contact'],
                'কেন্দ্রের ইমেইল' => $referral['diagnostic_email'],
                'যাচাইয়ের তারিখ' => $referral['diagnostic_checked_on'],
            ] as $label => $value): ?>
                <?php if ($value !== null): ?>
                    <dt lang="bn"><?= programEscape($label) ?></dt><dd><?= nl2br(programEscape($value)) ?></dd>
                <?php endif; ?>
            <?php endforeach; ?>
        </dl>
        <p lang="bn">যাওয়ার আগে ফোন করে পরীক্ষার সময় ও মোট মূল্য আবার জেনে নিন।</p>
    <?php endif; ?>
    <p><strong>Referring GP / রেফারকারী চিকিৎসক</strong><br><?= programEscape($referral['professional_name']) ?>
        <?php foreach (['qualifications', 'designation', 'issuer_specialty'] as $field): ?>
            <?php if (!empty($referral[$field])): ?><br><?= programEscape($referral[$field]) ?><?php endif; ?>
        <?php endforeach; ?>
        <br>BMDC registration number: <?= programEscape($referral['registration_number']) ?>
    </p>
    <p>GP signature (if signed in person) __________________________________</p>
    <p lang="bn">এই চিঠি হাসপাতালে সঙ্গে নিন। হাসপাতালে অ্যাপয়েন্টমেন্ট বা ভর্তি আলাদাভাবে নিশ্চিত করুন।</p>
</article>
