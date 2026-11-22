<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit("This demo-data seeder is available from the command line only.\n");
}

function demoSeedExecute(Database $database, string $query, array $params = []): int
{
    $types = '';
    foreach ($params as $param) {
        $types .= is_int($param) ? 'i' : (is_float($param) ? 'd' : 's');
    }

    return $database->execute($query, $params, $types);
}

function demoSeedUser(Database $database, array $account, string $passwordHash, ?int $createdBy): int
{
    $byUsername = $database->fetchOne(
        'SELECT id, username, email FROM users WHERE username = ? LIMIT 1',
        [$account['username']],
        's'
    );
    $byEmail = $database->fetchOne(
        'SELECT id, username, email FROM users WHERE email = ? LIMIT 1',
        [$account['email']],
        's'
    );

    if ($byUsername && $byEmail && (int) $byUsername['id'] !== (int) $byEmail['id']) {
        throw new RuntimeException('A demo username and email belong to different accounts.');
    }

    $existing = $byUsername ?: $byEmail;
    if ($existing && ($existing['username'] !== $account['username'] || $existing['email'] !== $account['email'])) {
        throw new RuntimeException('Refusing to overwrite an account that does not match the demo username and email.');
    }

    $values = [
        $account['username'],
        $account['email'],
        $passwordHash,
        $account['fullname'],
        $account['role'],
        $account['is_active'],
        $account['status'],
        $account['barangay'],
        $account['provider_type'],
        $account['approval_remark'],
        $createdBy,
    ];

    if ($existing) {
        demoSeedExecute(
            $database,
            'UPDATE users
             SET username = ?, email = ?, password = ?, fullname = ?, role = ?, is_active = ?,
                 status = ?, barangay = ?, provider_type = ?, provider_document_path = NULL,
                 temp_password_required = 0, approval_remark = ?, created_by = ?
             WHERE id = ?',
            array_merge($values, [(int) $existing['id']])
        );
        return (int) $existing['id'];
    }

    demoSeedExecute(
        $database,
        'INSERT INTO users
         (username, email, password, fullname, role, is_active, status, barangay, provider_type,
          provider_document_path, temp_password_required, approval_remark, created_by, created_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, 0, ?, ?, NOW())',
        $values
    );

    return (int) $database->lastInsertId();
}

function demoSeedRoleProfile(Database $database, int $userId, string $role, array $details): void
{
    $fields = [
        'role',
        'job_title',
        'department',
        'office_location',
        'bio',
        'official_position',
        'term_start',
        'term_end',
        'office_contact',
        'organization_name',
        'industry',
        'organization_address',
        'website',
        'hiring_focus',
        'accreditation',
        'training_specializations',
    ];
    $values = [$userId];
    foreach ($fields as $field) {
        $values[] = $field === 'role' ? $role : ($details[$field] ?? null);
    }
    $updates = [];
    foreach (array_slice($fields, 1) as $field) {
        $updates[] = "{$field} = VALUES({$field})";
    }

    demoSeedExecute(
        $database,
        'INSERT INTO user_role_profiles
         (user_id, ' . implode(', ', $fields) . ')
         VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ')
         ON DUPLICATE KEY UPDATE role = VALUES(role), ' . implode(', ', $updates),
        $values
    );
}

function demoSeedProfile(Database $database, array $profile, int $lydoId): int
{
    $existing = $database->fetchOne(
        'SELECT id, first_name, last_name FROM osy_profiles WHERE email = ? LIMIT 1',
        [$profile['email']],
        's'
    );
    if ($existing && ($existing['first_name'] !== $profile['first_name'] || $existing['last_name'] !== $profile['last_name'])) {
        throw new RuntimeException('Refusing to overwrite a profile that does not match the demo email and name.');
    }

    $isVerified = $profile['verification_status'] === 'Verified';
    $values = [
        $profile['profile_type'],
        $profile['first_name'],
        $profile['middle_name'],
        $profile['last_name'],
        $profile['email'],
        null,
        $profile['age'],
        $profile['gender'],
        'Single',
        $profile['education_level'],
        $profile['barangay'],
        $profile['primary_skill'],
        $profile['skills'],
        $profile['interests'],
        $profile['status'],
        $profile['date_of_birth'],
        $profile['registration_status'],
        $profile['verification_status'],
        $profile['verification_remark'],
        $isVerified ? 1 : 0,
        $isVerified ? $lydoId : null,
        $isVerified ? date('Y-m-d H:i:s') : null,
        $lydoId,
    ];
    $columns = [
        'profile_type',
        'first_name',
        'middle_name',
        'last_name',
        'email',
        'phone',
        'age',
        'gender',
        'civil_status',
        'education_level',
        'barangay',
        'primary_skill',
        'skills',
        'interests',
        'status',
        'date_of_birth',
        'registration_status',
        'verification_status',
        'verification_remark',
        'consent_accepted',
        'approved_by',
        'approved_at',
        'created_by',
    ];

    if ($existing) {
        $assignments = array_map(static fn(string $column): string => "{$column} = ?", $columns);
        demoSeedExecute(
            $database,
            'UPDATE osy_profiles SET ' . implode(', ', $assignments) . ', updated_at = NOW() WHERE id = ?',
            array_merge($values, [(int) $existing['id']])
        );
        return (int) $existing['id'];
    }

    demoSeedExecute(
        $database,
        'INSERT INTO osy_profiles (' . implode(', ', $columns) . ', created_at, updated_at)
         VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ', NOW(), NOW())',
        $values
    );

    return (int) $database->lastInsertId();
}

function demoSeedOpportunity(Database $database, array $opportunity): int
{
    $existing = $database->fetchOne(
        'SELECT id FROM opportunities WHERE title = ? AND provider_id = ? LIMIT 1',
        [$opportunity['title'], $opportunity['provider_id']],
        'si'
    );
    $fields = [
        'title',
        'type',
        'employment_type',
        'work_schedule',
        'experience_req',
        'training_provider',
        'duration',
        'modality',
        'location',
        'compensation',
        'benefits',
        'certification',
        'description',
        'total_slots',
        'deadline',
        'age_min',
        'age_max',
        'status',
        'created_by',
        'provider_id',
    ];
    $values = [];
    foreach ($fields as $field) {
        $values[] = $opportunity[$field] ?? null;
    }

    if ($existing) {
        $assignments = array_map(static fn(string $field): string => "{$field} = ?", $fields);
        demoSeedExecute(
            $database,
            'UPDATE opportunities SET ' . implode(', ', $assignments) . ', updated_at = NOW() WHERE id = ?',
            array_merge($values, [(int) $existing['id']])
        );
        $opportunityId = (int) $existing['id'];
    } else {
        demoSeedExecute(
            $database,
            'INSERT INTO opportunities (' . implode(', ', $fields) . ', created_at, updated_at)
             VALUES (' . implode(', ', array_fill(0, count($values), '?')) . ', NOW(), NOW())',
            $values
        );
        $opportunityId = (int) $database->lastInsertId();
    }

    demoSeedExecute($database, 'DELETE FROM opportunity_required_skills WHERE opportunity_id = ?', [$opportunityId]);
    foreach ($opportunity['required_skills'] as $skill) {
        demoSeedExecute(
            $database,
            'INSERT INTO opportunity_required_skills (opportunity_id, skill, importance_level, created_at)
             VALUES (?, ?, ?, NOW())',
            [$opportunityId, $skill['skill'], $skill['importance_level']]
        );
    }

    return $opportunityId;
}

function demoSeedNotification(Database $database, array $notification): int
{
    $existing = $database->fetchOne(
        "SELECT id FROM notifications
         WHERE title = ? AND recipient_type = 'Specific' AND recipient_id = ? AND created_by = ?
         LIMIT 1",
        [$notification['title'], $notification['recipient_id'], $notification['created_by']],
        'sii'
    );
    $values = [
        $notification['title'],
        $notification['message'],
        $notification['type'],
        $notification['status'],
    ];
    if ($existing) {
        demoSeedExecute(
            $database,
            "UPDATE notifications SET message = ?, type = ?, status = ? WHERE id = ?",
            [$notification['message'], $notification['type'], $notification['status'], (int) $existing['id']]
        );
        return (int) $existing['id'];
    }

    demoSeedExecute(
        $database,
        "INSERT INTO notifications
         (title, message, type, recipient_type, recipient_id, status, created_by, created_at)
         VALUES (?, ?, ?, 'Specific', ?, ?, ?, NOW())",
        [
            $notification['title'],
            $notification['message'],
            $notification['type'],
            $notification['recipient_id'],
            $notification['status'],
            $notification['created_by'],
        ]
    );

    return (int) $database->lastInsertId();
}

function demoSeedTemplate(Database $database, array $template, int $lydoId): void
{
    $existing = $database->fetchOne(
        'SELECT id FROM notification_templates WHERE name = ? AND created_by = ? LIMIT 1',
        [$template['name'], $lydoId],
        'si'
    );
    if ($existing) {
        demoSeedExecute(
            $database,
            'UPDATE notification_templates SET subject = ?, body = ?, type = ?, updated_at = NOW() WHERE id = ?',
            [$template['subject'], $template['body'], $template['type'], (int) $existing['id']]
        );
        return;
    }

    demoSeedExecute(
        $database,
        'INSERT INTO notification_templates (name, subject, body, type, created_by, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, NOW(), NOW())',
        [$template['name'], $template['subject'], $template['body'], $template['type'], $lydoId]
    );
}

function demoSeedMessage(Database $database, Messages $messages, array $message): void
{
    $existing = $database->fetchOne(
        'SELECT id FROM messages
         WHERE sender_type = ? AND sender_id = ? AND recipient_type = ? AND recipient_id = ? AND message = ?
         LIMIT 1',
        [
            $message['sender_type'],
            $message['sender_id'],
            $message['recipient_type'],
            $message['recipient_id'],
            $message['message'],
        ],
        'sisis'
    );
    if ($existing) {
        return;
    }

    $result = $messages->sendMessage($message);
    if (empty($result['success'])) {
        throw new RuntimeException('Could not seed a demo conversation: ' . ($result['message'] ?? 'unknown error'));
    }
}

$arguments = array_slice($argv, 1);
if (in_array('--help', $arguments, true)) {
    echo "Usage: php seed_demo_data.php [--apply]\n";
    echo "Preview is the default. Applying requires an explicit database confirmation and password environment variable.\n";
    exit(0);
}
if (count(array_diff($arguments, ['--apply'])) > 0) {
    fwrite(STDERR, "Unknown option. Use --help for usage.\n");
    exit(2);
}

$runPlan = [
    'accounts' => 17,
    'youth profiles' => 8,
    'opportunities' => 7,
    'matches and applications' => 15,
    'notifications' => 8,
    'notification templates' => 3,
    'in-app messages' => 4,
];

if (!in_array('--apply', $arguments, true)) {
    echo "Panaon Youth Portal synthetic demo-data preview\n";
    foreach ($runPlan as $label => $count) {
        echo "- {$count} {$label}\n";
    }
    echo "No demo rows were written. Use --apply with explicit local database confirmation to seed them.\n";
    exit(0);
}

require_once __DIR__ . '/init.php';
require_once __DIR__ . '/Classes/Messages.php';

$accounts = [
    [
        'key' => 'lydo',
        'username' => 'demo_lydo',
        'email' => 'demo.lydo@panaon.example.test',
        'fullname' => 'Mateo Andres Villanueva',
        'role' => 'lydo',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => null,
        'provider_type' => null,
        'approval_remark' => null,
        'role_profile' => [
            'job_title' => 'Municipal Youth Development Officer (demo)',
            'department' => 'Local Youth Development Office',
            'office_location' => 'Panaon, Misamis Occidental, Philippines',
            'bio' => 'Synthetic local demo account.',
        ],
    ],
    [
        'key' => 'sk_baga',
        'username' => 'demo_sk_baga',
        'email' => 'demo.sk.baga@panaon.example.test',
        'fullname' => 'Ana Patricia Dela Cruz',
        'role' => 'sk_chairman',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Baga',
        'provider_type' => null,
        'approval_remark' => null,
        'role_profile' => [
            'office_location' => 'Baga, Panaon, Misamis Occidental, Philippines',
            'official_position' => 'Sample barangay youth representative (demo)',
            'bio' => 'Synthetic barangay-scoped demo account.',
        ],
    ],
    [
        'key' => 'sk_bangko',
        'username' => 'demo_sk_bangko',
        'email' => 'demo.sk.bangko@panaon.example.test',
        'fullname' => 'Ramon Miguel Reyes',
        'role' => 'sk_chairman',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Bangko',
        'provider_type' => null,
        'approval_remark' => null,
        'role_profile' => [
            'office_location' => 'Bangko, Panaon, Misamis Occidental, Philippines',
            'official_position' => 'Sample barangay youth representative (demo)',
            'bio' => 'Synthetic barangay-scoped demo account.',
        ],
    ],
    [
        'key' => 'sk_poblacion',
        'username' => 'demo_sk_poblacion',
        'email' => 'demo.sk.poblacion@panaon.example.test',
        'fullname' => 'Katrina Mae Santos',
        'role' => 'sk_chairman',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Poblacion',
        'provider_type' => null,
        'approval_remark' => null,
        'role_profile' => [
            'office_location' => 'Poblacion, Panaon, Misamis Occidental, Philippines',
            'official_position' => 'Sample barangay youth representative (demo)',
            'bio' => 'Synthetic barangay-scoped demo account.',
        ],
    ],
    [
        'key' => 'employer_agri',
        'username' => 'demo_employer_agri',
        'email' => 'demo.employer.agri@panaon.example.test',
        'fullname' => 'Lourdes Mae Fernandez',
        'role' => 'employer',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Baga',
        'provider_type' => 'employer',
        'approval_remark' => null,
        'role_profile' => [
            'organization_name' => 'Panaon Agri Supply Cooperative (demo)',
            'industry' => 'Agriculture and local services',
            'organization_address' => 'Baga, Panaon, Misamis Occidental, Philippines',
            'hiring_focus' => 'Entry-level agriculture, inventory, and community services roles.',
            'bio' => 'Fictional employer for local demo use only.',
        ],
    ],
    [
        'key' => 'employer_market',
        'username' => 'demo_employer_market',
        'email' => 'demo.employer.market@panaon.example.test',
        'fullname' => 'Danilo Jose Bautista',
        'role' => 'employer',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Poblacion',
        'provider_type' => 'employer',
        'approval_remark' => null,
        'role_profile' => [
            'organization_name' => 'Panaon Community Market Cooperative (demo)',
            'industry' => 'Retail and customer service',
            'organization_address' => 'Poblacion, Panaon, Misamis Occidental, Philippines',
            'hiring_focus' => 'Entry-level retail, sales, and customer service roles.',
            'bio' => 'Fictional employer for local demo use only.',
        ],
    ],
    [
        'key' => 'training_skills',
        'username' => 'demo_training_skills',
        'email' => 'demo.training.skills@panaon.example.test',
        'fullname' => 'Rowena Grace Manalo',
        'role' => 'training_provider',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Camanucan',
        'provider_type' => 'training_provider',
        'approval_remark' => null,
        'role_profile' => [
            'organization_name' => 'Misamis Occidental Community Skills Center (demo)',
            'industry' => 'Technical and vocational learning',
            'organization_address' => 'Camanucan, Panaon, Misamis Occidental, Philippines',
            'training_specializations' => 'Introductory welding, food preparation, and workplace safety.',
            'bio' => 'Fictional training provider for local demo use only.',
        ],
    ],
    [
        'key' => 'training_digital',
        'username' => 'demo_training_digital',
        'email' => 'demo.training.digital@panaon.example.test',
        'fullname' => 'Maricel Anne Lim',
        'role' => 'training_provider',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Dela Paz',
        'provider_type' => 'training_provider',
        'approval_remark' => null,
        'role_profile' => [
            'organization_name' => 'Panaon Digital Learning Hub (demo)',
            'industry' => 'Digital and community learning',
            'organization_address' => 'Dela Paz, Panaon, Misamis Occidental, Philippines',
            'training_specializations' => 'Computer literacy, bookkeeping, and digital office skills.',
            'bio' => 'Fictional training provider for local demo use only.',
        ],
    ],
    [
        'key' => 'employer_pending',
        'username' => 'demo_employer_pending',
        'email' => 'demo.employer.pending@panaon.example.test',
        'fullname' => 'Cecilia Mae Ramos',
        'role' => 'employer',
        'is_active' => 0,
        'status' => 'Pending',
        'barangay' => 'Bangko',
        'provider_type' => 'employer',
        'approval_remark' => 'Synthetic pending provider registration; no supporting document is supplied.',
        'role_profile' => [
            'organization_name' => 'Panaon Youth Livelihood Network (demo)',
            'industry' => 'Community livelihood',
            'organization_address' => 'Bangko, Panaon, Misamis Occidental, Philippines',
            'hiring_focus' => 'Sample pending employer record for LYDO review.',
            'bio' => 'Fictional pending provider for local demo use only.',
        ],
    ],
    [
        'key' => 'beatriz',
        'username' => 'demo_youth_beatriz',
        'email' => 'demo.beatriz@panaon.example.test',
        'fullname' => 'Beatriz Mae Dela Cruz',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Poblacion',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'angelo',
        'username' => 'demo_youth_angelo',
        'email' => 'demo.angelo@panaon.example.test',
        'fullname' => 'Angelo Luis Reyes',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Baga',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'gabriela',
        'username' => 'demo_youth_gabriela',
        'email' => 'demo.gabriela@panaon.example.test',
        'fullname' => 'Gabriela Anne Mendoza',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Bangko',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'carlo',
        'username' => 'demo_youth_carlo',
        'email' => 'demo.carlo@panaon.example.test',
        'fullname' => 'Carlo Jose Santos',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Camanucan',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'teresa',
        'username' => 'demo_youth_teresa',
        'email' => 'demo.teresa@panaon.example.test',
        'fullname' => 'Teresa Mae Villanueva',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Dela Paz',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'joaquin',
        'username' => 'demo_youth_joaquin',
        'email' => 'demo.joaquin@panaon.example.test',
        'fullname' => 'Joaquin Rafael Bautista',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Poblacion',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'jasmine',
        'username' => 'demo_youth_jasmine',
        'email' => 'demo.jasmine@panaon.example.test',
        'fullname' => 'Jasmine Elena Flores',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Baga',
        'provider_type' => null,
        'approval_remark' => null,
    ],
    [
        'key' => 'emilio',
        'username' => 'demo_youth_emilio',
        'email' => 'demo.emilio@panaon.example.test',
        'fullname' => 'Emilio Andres Bautista',
        'role' => 'youth',
        'is_active' => 1,
        'status' => 'Active',
        'barangay' => 'Bangko',
        'provider_type' => null,
        'approval_remark' => null,
    ],
];

$profiles = [
    [
        'key' => 'beatriz',
        'profile_type' => 'OSY',
        'first_name' => 'Beatriz',
        'middle_name' => 'Mae',
        'last_name' => 'Dela Cruz',
        'email' => 'demo.beatriz@panaon.example.test',
        'age' => 21,
        'gender' => 'Female',
        'education_level' => 'High School Graduate',
        'barangay' => 'Poblacion',
        'primary_skill' => 'Food preparation',
        'skills' => 'Food preparation, Cooking, Customer service',
        'interests' => 'Community livelihood, Baking',
        'status' => 'Active',
        'date_of_birth' => '2005-04-15',
        'registration_status' => 'Approved',
        'verification_status' => 'Verified',
        'verification_remark' => 'Synthetic demo profile; no real identity documents are attached.',
    ],
    [
        'key' => 'angelo',
        'profile_type' => 'OSY',
        'first_name' => 'Angelo',
        'middle_name' => 'Luis',
        'last_name' => 'Reyes',
        'email' => 'demo.angelo@panaon.example.test',
        'age' => 20,
        'gender' => 'Male',
        'education_level' => 'High School Graduate',
        'barangay' => 'Baga',
        'primary_skill' => 'Welding',
        'skills' => 'Welding, Metal fabrication, Safety procedures',
        'interests' => 'Technical trades, Construction',
        'status' => 'Active',
        'date_of_birth' => '2006-02-08',
        'registration_status' => 'Submitted',
        'verification_status' => 'Pending',
        'verification_remark' => 'Synthetic demo profile awaiting barangay review.',
    ],
    [
        'key' => 'gabriela',
        'profile_type' => 'Regular',
        'first_name' => 'Gabriela',
        'middle_name' => 'Anne',
        'last_name' => 'Mendoza',
        'email' => 'demo.gabriela@panaon.example.test',
        'age' => 19,
        'gender' => 'Female',
        'education_level' => 'Senior High School Graduate',
        'barangay' => 'Bangko',
        'primary_skill' => 'Computer literacy',
        'skills' => 'Computer literacy, Data entry, Customer service',
        'interests' => 'Digital services, Office administration',
        'status' => 'In Training',
        'date_of_birth' => '2007-06-11',
        'registration_status' => 'Approved',
        'verification_status' => 'Verified',
        'verification_remark' => 'Synthetic demo profile; no real identity documents are attached.',
    ],
    [
        'key' => 'carlo',
        'profile_type' => 'OSY',
        'first_name' => 'Carlo',
        'middle_name' => 'Jose',
        'last_name' => 'Santos',
        'email' => 'demo.carlo@panaon.example.test',
        'age' => 22,
        'gender' => 'Male',
        'education_level' => 'High School Undergraduate',
        'barangay' => 'Camanucan',
        'primary_skill' => 'Agriculture',
        'skills' => 'Agriculture, Inventory, Packaging',
        'interests' => 'Crop production, Local enterprise',
        'status' => 'Active',
        'date_of_birth' => '2004-01-19',
        'registration_status' => 'Submitted',
        'verification_status' => 'Pending',
        'verification_remark' => 'Synthetic demo profile awaiting barangay review.',
    ],
    [
        'key' => 'teresa',
        'profile_type' => 'Regular',
        'first_name' => 'Teresa',
        'middle_name' => 'Mae',
        'last_name' => 'Villanueva',
        'email' => 'demo.teresa@panaon.example.test',
        'age' => 18,
        'gender' => 'Female',
        'education_level' => 'Senior High School Undergraduate',
        'barangay' => 'Dela Paz',
        'primary_skill' => 'Sales',
        'skills' => 'Sales, Customer service, Inventory',
        'interests' => 'Retail, Entrepreneurship',
        'status' => 'Active',
        'date_of_birth' => '2008-05-23',
        'registration_status' => 'Drafting',
        'verification_status' => 'Drafting',
        'verification_remark' => 'Synthetic demo profile; draft information only.',
    ],
    [
        'key' => 'joaquin',
        'profile_type' => 'OSY',
        'first_name' => 'Joaquin',
        'middle_name' => 'Rafael',
        'last_name' => 'Bautista',
        'email' => 'demo.joaquin@panaon.example.test',
        'age' => 24,
        'gender' => 'Male',
        'education_level' => 'High School Graduate',
        'barangay' => 'Poblacion',
        'primary_skill' => 'Driving',
        'skills' => 'Driving, Customer service, Logistics',
        'interests' => 'Transport, Delivery services',
        'status' => 'Employed',
        'date_of_birth' => '2002-03-02',
        'registration_status' => 'Approved',
        'verification_status' => 'Verified',
        'verification_remark' => 'Synthetic demo profile; no real identity documents are attached.',
    ],
    [
        'key' => 'jasmine',
        'profile_type' => 'Regular',
        'first_name' => 'Jasmine',
        'middle_name' => 'Elena',
        'last_name' => 'Flores',
        'email' => 'demo.jasmine@panaon.example.test',
        'age' => 20,
        'gender' => 'Female',
        'education_level' => 'College Undergraduate',
        'barangay' => 'Baga',
        'primary_skill' => 'Bookkeeping',
        'skills' => 'Basic bookkeeping, Computer literacy, Data entry',
        'interests' => 'Education, Office administration',
        'status' => 'Active',
        'date_of_birth' => '2006-08-17',
        'registration_status' => 'Approved',
        'verification_status' => 'Verified',
        'verification_remark' => 'Synthetic demo profile; no real identity documents are attached.',
    ],
    [
        'key' => 'emilio',
        'profile_type' => 'OSY',
        'first_name' => 'Emilio',
        'middle_name' => 'Andres',
        'last_name' => 'Bautista',
        'email' => 'demo.emilio@panaon.example.test',
        'age' => 19,
        'gender' => 'Male',
        'education_level' => 'High School Graduate',
        'barangay' => 'Bangko',
        'primary_skill' => 'Welding',
        'skills' => 'Welding, Metal fabrication',
        'interests' => 'Technical trades, Livelihood',
        'status' => 'In Training',
        'date_of_birth' => '2007-09-06',
        'registration_status' => 'Submitted',
        'verification_status' => 'Action Required',
        'verification_remark' => 'Synthetic demo profile; review is needed because no identity documents are attached.',
    ],
];

$confirmedDatabase = getenv('DEMO_SEED_CONFIRM_DATABASE');
$demoPassword = getenv('DEMO_SEED_PASSWORD');
if (!in_array(strtolower((string) DB_HOST), ['localhost', '127.0.0.1', '::1', 'db'], true)) {
    fwrite(STDERR, "Refusing to seed a non-local database host.\n");
    exit(2);
}
if (!$confirmedDatabase || !hash_equals((string) DB_NAME, $confirmedDatabase)) {
    fwrite(STDERR, "Set DEMO_SEED_CONFIRM_DATABASE to the exact database name configured for this local run.\n");
    exit(2);
}
if (!$demoPassword || strlen($demoPassword) < 12
    || !preg_match('/[A-Z]/', $demoPassword)
    || !preg_match('/[a-z]/', $demoPassword)
    || !preg_match('/\d/', $demoPassword)
    || !preg_match('/[^a-zA-Z0-9]/', $demoPassword)) {
    fwrite(STDERR, "DEMO_SEED_PASSWORD must be at least 12 characters and include upper/lowercase letters, a number, and a symbol.\n");
    exit(2);
}

$passwordHash = password_hash($demoPassword, PASSWORD_DEFAULT);
if ($passwordHash === false) {
    fwrite(STDERR, "Unable to hash the demo account password.\n");
    exit(1);
}

$accountIds = [];
$profileIds = [];
$opportunityIds = [];
$database->beginTransaction();

try {
    foreach ($accounts as $account) {
        $creatorId = isset($accountIds['lydo']) ? $accountIds['lydo'] : null;
        $accountIds[$account['key']] = demoSeedUser($database, $account, $passwordHash, $creatorId);
        if (isset($account['role_profile'])) {
            demoSeedRoleProfile($database, $accountIds[$account['key']], $account['role'], $account['role_profile']);
        }
    }

    foreach ($profiles as $profile) {
        $profileIds[$profile['key']] = demoSeedProfile($database, $profile, $accountIds['lydo']);
    }

    $today = new DateTimeImmutable('today');
    $openDeadline = $today->modify('+60 days')->format('Y-m-d');
    $closedDeadline = $today->modify('-7 days')->format('Y-m-d');
    $opportunities = [
        [
            'key' => 'produce_packing',
            'title' => 'Baga Community Produce Packing Assistant (Demo)',
            'type' => 'Job Opening',
            'employment_type' => 'Full-time',
            'work_schedule' => 'Day shift',
            'experience_req' => 'Entry-level',
            'training_provider' => null,
            'duration' => null,
            'modality' => null,
            'location' => 'Baga, Panaon, Misamis Occidental, Philippines',
            'compensation' => 'PHP 13,000-16,000 per month (demo)',
            'benefits' => 'Sample listing only; confirm actual terms with the provider.',
            'certification' => null,
            'description' => 'Fictional entry-level role supporting produce preparation, packing, and inventory at a local cooperative.',
            'total_slots' => 3,
            'deadline' => $openDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Open',
            'created_by' => $accountIds['employer_agri'],
            'provider_id' => $accountIds['employer_agri'],
            'required_skills' => [
                ['skill' => 'Agriculture', 'importance_level' => 'Preferred'],
                ['skill' => 'Inventory', 'importance_level' => 'Required'],
                ['skill' => 'Packaging', 'importance_level' => 'Preferred'],
            ],
        ],
        [
            'key' => 'market_service',
            'title' => 'Panaon Market Service Associate (Demo)',
            'type' => 'Job Opening',
            'employment_type' => 'Full-time',
            'work_schedule' => 'Day shift',
            'experience_req' => 'Entry-level',
            'training_provider' => null,
            'duration' => null,
            'modality' => null,
            'location' => 'Poblacion, Panaon, Misamis Occidental, Philippines',
            'compensation' => 'PHP 12,000-15,000 per month (demo)',
            'benefits' => 'Sample listing only; confirm actual terms with the provider.',
            'certification' => null,
            'description' => 'Fictional retail role practicing customer service, sales, and stock organization.',
            'total_slots' => 2,
            'deadline' => $openDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Open',
            'created_by' => $accountIds['employer_market'],
            'provider_id' => $accountIds['employer_market'],
            'required_skills' => [
                ['skill' => 'Customer service', 'importance_level' => 'Required'],
                ['skill' => 'Sales', 'importance_level' => 'Preferred'],
                ['skill' => 'Inventory', 'importance_level' => 'Nice to have'],
            ],
        ],
        [
            'key' => 'welding_training',
            'title' => 'Basic Welding and Metalwork Workshop (Demo)',
            'type' => 'Vocational Training',
            'employment_type' => null,
            'work_schedule' => null,
            'experience_req' => null,
            'training_provider' => 'Misamis Occidental Community Skills Center (demo)',
            'duration' => '8 weeks',
            'modality' => 'Face-to-face',
            'location' => 'Camanucan, Panaon, Misamis Occidental, Philippines',
            'compensation' => null,
            'benefits' => 'Sample training listing; no real enrollment or funding is implied.',
            'certification' => 'Demo completion certificate; not an accreditation claim.',
            'description' => 'Fictional introductory workshop covering metalwork fundamentals and safe tool handling.',
            'total_slots' => 12,
            'deadline' => $openDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Open',
            'created_by' => $accountIds['training_skills'],
            'provider_id' => $accountIds['training_skills'],
            'required_skills' => [
                ['skill' => 'Welding', 'importance_level' => 'Required'],
                ['skill' => 'Metal fabrication', 'importance_level' => 'Preferred'],
                ['skill' => 'Safety procedures', 'importance_level' => 'Required'],
            ],
        ],
        [
            'key' => 'digital_training',
            'title' => 'Digital Office and Bookkeeping Skills (Demo)',
            'type' => 'Vocational Training',
            'employment_type' => null,
            'work_schedule' => null,
            'experience_req' => null,
            'training_provider' => 'Panaon Digital Learning Hub (demo)',
            'duration' => '6 weeks',
            'modality' => 'Blended learning',
            'location' => 'Dela Paz, Panaon, Misamis Occidental, Philippines',
            'compensation' => null,
            'benefits' => 'Sample training listing; no real enrollment or funding is implied.',
            'certification' => 'Demo completion certificate; not an accreditation claim.',
            'description' => 'Fictional course covering computer literacy, spreadsheet basics, and introductory bookkeeping.',
            'total_slots' => 16,
            'deadline' => $openDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Open',
            'created_by' => $accountIds['training_digital'],
            'provider_id' => $accountIds['training_digital'],
            'required_skills' => [
                ['skill' => 'Computer literacy', 'importance_level' => 'Required'],
                ['skill' => 'Data entry', 'importance_level' => 'Preferred'],
                ['skill' => 'Basic bookkeeping', 'importance_level' => 'Preferred'],
            ],
        ],
        [
            'key' => 'food_training',
            'title' => 'Community Food Preparation Skills (Demo)',
            'type' => 'Vocational Training',
            'employment_type' => null,
            'work_schedule' => null,
            'experience_req' => null,
            'training_provider' => 'Misamis Occidental Community Skills Center (demo)',
            'duration' => '4 weeks',
            'modality' => 'Face-to-face',
            'location' => 'Poblacion, Panaon, Misamis Occidental, Philippines',
            'compensation' => null,
            'benefits' => 'Sample training listing; no real enrollment or funding is implied.',
            'certification' => 'Demo completion certificate; not an accreditation claim.',
            'description' => 'Fictional community workshop introducing food preparation, kitchen organization, and safe handling.',
            'total_slots' => 10,
            'deadline' => $openDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Open',
            'created_by' => $accountIds['training_skills'],
            'provider_id' => $accountIds['training_skills'],
            'required_skills' => [
                ['skill' => 'Food preparation', 'importance_level' => 'Required'],
                ['skill' => 'Cooking', 'importance_level' => 'Preferred'],
                ['skill' => 'Food safety', 'importance_level' => 'Required'],
            ],
        ],
        [
            'key' => 'youth_grant',
            'title' => 'Panaon Youth Skills Starter Training (Demo)',
            'type' => 'Vocational Training',
            'employment_type' => null,
            'work_schedule' => null,
            'experience_req' => null,
            'training_provider' => 'Panaon Digital Learning Hub (demo)',
            'duration' => 'One-time sample training',
            'modality' => 'Application review',
            'location' => 'Panaon, Misamis Occidental, Philippines',
            'compensation' => null,
            'benefits' => 'Fictional sample of a learning-materials allowance; no real funding is offered.',
            'certification' => null,
            'description' => 'Demo vocational training listing for practicing discovery, eligibility review, and application status tracking.',
            'total_slots' => 8,
            'deadline' => $openDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Open',
            'created_by' => $accountIds['training_digital'],
            'provider_id' => $accountIds['training_digital'],
            'required_skills' => [],
        ],
        [
            'key' => 'closed_seedling_job',
            'title' => 'Seasonal Seedling Nursery Assistant (Demo - Closed)',
            'type' => 'Job Opening',
            'employment_type' => 'Seasonal',
            'work_schedule' => 'Day shift',
            'experience_req' => 'Entry-level',
            'training_provider' => null,
            'duration' => null,
            'modality' => null,
            'location' => 'Bangko, Panaon, Misamis Occidental, Philippines',
            'compensation' => 'PHP 500 per day (demo)',
            'benefits' => 'Sample historical listing only.',
            'certification' => null,
            'description' => 'Fictional closed listing retained to exercise status and report filters.',
            'total_slots' => 2,
            'deadline' => $closedDeadline,
            'age_min' => 18,
            'age_max' => 24,
            'status' => 'Closed',
            'created_by' => $accountIds['employer_agri'],
            'provider_id' => $accountIds['employer_agri'],
            'required_skills' => [
                ['skill' => 'Agriculture', 'importance_level' => 'Required'],
            ],
        ],
    ];

    foreach ($opportunities as $opportunity) {
        $opportunityIds[$opportunity['key']] = demoSeedOpportunity($database, $opportunity);
    }

    $matchRows = [
        ['beatriz', 'food_training', 1, 'Training Started'],
        ['beatriz', 'youth_grant', 1, 'Pending'],
        ['angelo', 'welding_training', 1, 'Pending'],
        ['gabriela', 'digital_training', 1, 'Training Completed'],
        ['carlo', 'produce_packing', 1, 'Pending'],
        ['teresa', 'market_service', 1, 'Rejected'],
        ['joaquin', 'market_service', 1, 'Hired'],
        ['jasmine', 'youth_grant', 1, 'Accepted'],
        ['emilio', 'welding_training', 1, 'In Progress'],
        ['gabriela', 'market_service', 1, 'Pending'],
        ['angelo', 'produce_packing', 0, 'Pending'],
        ['beatriz', 'market_service', 0, 'Pending'],
        ['carlo', 'welding_training', 0, 'Pending'],
        ['joaquin', 'produce_packing', 0, 'Pending'],
        ['jasmine', 'market_service', 0, 'Pending'],
    ];
    $matching = new Matching($database);
    foreach ($matchRows as [$profileKey, $opportunityKey, $isApplication, $status]) {
        $profileId = $profileIds[$profileKey];
        $opportunityId = $opportunityIds[$opportunityKey];
        $profile = $database->fetchOne('SELECT * FROM osy_profiles WHERE id = ?', [$profileId], 'i');
        $opportunity = $database->fetchOne('SELECT * FROM opportunities WHERE id = ?', [$opportunityId], 'i');
        $requiredSkills = $database->fetchAll(
            'SELECT skill FROM opportunity_required_skills WHERE opportunity_id = ?',
            [$opportunityId],
            'i'
        );
        $score = $matching->calculateProfileBreakdown($profile, $opportunity, $requiredSkills, false)['score'];
        $note = $isApplication
            ? 'Synthetic demo application for local workflow testing.'
            : 'Synthetic demo recommendation for local workflow testing.';
        demoSeedExecute(
            $database,
            'INSERT INTO osy_matches
             (osy_id, opportunity_id, match_score, is_application, status, notes, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE match_score = VALUES(match_score), is_application = VALUES(is_application),
                 status = VALUES(status), notes = VALUES(notes), updated_at = NOW()',
            [$profileId, $opportunityId, $score, $isApplication, $status, $note]
        );
    }

    $notificationRows = [
        [
            'title' => 'Demo opportunity posted: food preparation workshop',
            'message' => 'A fictional food-preparation workshop is available in Poblacion, Panaon. Review the listing and decide whether to apply.',
            'type' => 'Opportunity',
            'recipient_key' => 'beatriz',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo application received',
            'message' => 'A sample application for the Baga Community Produce Packing Assistant listing is ready for provider review.',
            'type' => 'System',
            'recipient_key' => 'employer_agri',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo provider registration needs review',
            'message' => 'A fictional employer registration is pending. No supporting document was supplied in this demo record.',
            'type' => 'Reminder',
            'recipient_key' => 'lydo',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo training application status updated',
            'message' => 'A sample training application status is available in your application list.',
            'type' => 'Match',
            'recipient_key' => 'gabriela',
            'status' => 'Read',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo training reminder',
            'message' => 'The fictional Panaon Youth Skills Starter Training is open for applications in this demo dataset.',
            'type' => 'Reminder',
            'recipient_key' => 'jasmine',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo profile review required',
            'message' => 'This synthetic youth profile is marked Action Required to exercise the review workflow.',
            'type' => 'System',
            'recipient_key' => 'emilio',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo barangay registry activity',
            'message' => 'Sample profiles are available for the Baga barangay-scoped registry view.',
            'type' => 'System',
            'recipient_key' => 'sk_baga',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
        [
            'title' => 'Demo training applicants to review',
            'message' => 'Fictional training applications are available for review in your provider workspace.',
            'type' => 'Match',
            'recipient_key' => 'training_skills',
            'status' => 'Sent',
            'author_key' => 'lydo',
        ],
    ];
    foreach ($notificationRows as $notification) {
        $notification['recipient_id'] = $accountIds[$notification['recipient_key']];
        $notification['created_by'] = $accountIds[$notification['author_key']];
        $notificationId = demoSeedNotification($database, $notification);
        if ($notification['status'] === 'Read') {
            demoSeedExecute(
                $database,
                'INSERT INTO notification_reads (notification_id, user_id, read_at)
                 VALUES (?, ?, NOW())
                 ON DUPLICATE KEY UPDATE read_at = VALUES(read_at)',
                [$notificationId, $notification['recipient_id']]
            );
        }
    }

    $templates = [
        [
            'name' => 'Panaon Demo Opportunity Invitation',
            'subject' => 'A sample opportunity is available',
            'body' => 'Hi {{name}}, a demo opportunity called {{opportunity}} is available in Panaon. Sign in to review the sample listing.',
            'type' => 'SMS/Email',
        ],
        [
            'name' => 'Panaon Demo Application Update',
            'subject' => 'Sample application status update',
            'body' => 'Hi {{name}}, the sample application for {{opportunity}} has a status update. Please sign in to view it.',
            'type' => 'Email',
        ],
        [
            'name' => 'Panaon Demo Profile Review',
            'subject' => 'Sample profile review reminder',
            'body' => 'Hi {{name}}, your demo profile is marked {{status}}. Sign in to view the sample review details.',
            'type' => 'SMS',
        ],
    ];
    foreach ($templates as $template) {
        demoSeedTemplate($database, $template, $accountIds['lydo']);
    }

    $messages = new Messages($database);
    $conversation = [
        [
            'sender_type' => 'admin',
            'sender_id' => $accountIds['lydo'],
            'recipient_type' => 'osy',
            'recipient_id' => $profileIds['beatriz'],
            'message' => '[DEMO] Your sample profile is ready. You can review the fictional training and employment listings in the portal.',
        ],
        [
            'sender_type' => 'osy',
            'sender_id' => $profileIds['beatriz'],
            'recipient_type' => 'admin',
            'recipient_id' => $accountIds['lydo'],
            'message' => '[DEMO] I am interested in the sample food-preparation workshop. Where can I see its application status?',
        ],
        [
            'sender_type' => 'admin',
            'sender_id' => $accountIds['lydo'],
            'recipient_type' => 'osy',
            'recipient_id' => $profileIds['carlo'],
            'message' => '[DEMO] Your sample application is in the provider review queue. This is fictional activity for local testing.',
        ],
        [
            'sender_type' => 'osy',
            'sender_id' => $profileIds['carlo'],
            'recipient_type' => 'admin',
            'recipient_id' => $accountIds['lydo'],
            'message' => '[DEMO] Thank you. I will check the sample application page for updates.',
        ],
    ];
    foreach ($conversation as $message) {
        $message['sms_status'] = 'none';
        $message['email_status'] = 'none';
        demoSeedMessage($database, $messages, $message);
    }

    $database->commit();
} catch (Throwable $exception) {
    $database->rollback();
    fwrite(STDERR, 'Demo data seeding failed; changes were rolled back: ' . $exception->getMessage() . "\n");
    exit(1);
}

echo "Panaon Youth Portal demo data seeded successfully.\n";
foreach ($runPlan as $label => $count) {
    echo "- {$count} {$label}\n";
}
echo "Accounts share the password supplied in DEMO_SEED_PASSWORD. No email, SMS, push, or AI calls were made.\n";
