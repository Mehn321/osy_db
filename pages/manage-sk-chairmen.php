<?php
$pageTitle = 'Manage SK Chairmen';
require_once __DIR__ . '/../init.php';
require_once __DIR__ . '/../Classes/User.php';
require_once __DIR__ . '/../Classes/Reference.php';
require_once __DIR__ . '/../Classes/AuditLog.php';
require_once __DIR__ . '/../Classes/Notification.php';

requireLogin();
requireRole('lydo');

$reference = new Reference($database);
$barangays = $reference->getByCategory('barangay');
$userModel = new User($database);
$auditLog = new AuditLog($database);

$message = '';
$messageType = 'success';
$newChairmanPassword = null;

// Handle DELETE chairman
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_chairman'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Invalid or expired form submission.';
        $messageType = 'error';
    } else {
        try {
            $chairmanId = intval($_POST['chairman_id']);
            $database->execute("DELETE FROM users WHERE id = ? AND role = 'sk_chairman'", [$chairmanId], "i");
            $message = 'SK Chairman account deleted successfully.';
            $messageType = 'success';
            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                'Deleted SK Chairman account',
                'User',
                $chairmanId,
                ''
            );
        } catch (Exception $e) {
            $message = 'Error deleting SK Chairman: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

// Handle EDIT chairman details
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['edit_chairman'])) {
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'Invalid or expired form submission.';
        $messageType = 'error';
    } else {
        try {
            $chairmanId = intval($_POST['chairman_id']);
            $fullname = trim($_POST['fullname'] ?? '');
            $username = trim($_POST['username'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $barangay = trim($_POST['barangay'] ?? '');
            if ($fullname === '' || $username === '' || $email === '' || $barangay === '') {
                throw new Exception('All chairman details are required.');
            }
            $existing = $database->fetchOne(
                "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND id != ? AND status != 'Deleted' LIMIT 1",
                [$barangay, $chairmanId],
                'si'
            );
            if ($existing) {
                throw new Exception('Another SK Chairman is already assigned to this barangay.');
            }
            $database->execute(
                "UPDATE users SET fullname = ?, username = ?, email = ?, barangay = ? WHERE id = ? AND role = 'sk_chairman'",
                [$fullname, $username, $email, $barangay, $chairmanId],
                'ssssi'
            );
            $message = 'SK Chairman details updated successfully.';
            $messageType = 'success';
            $auditLog->logAction(
                $_SESSION['user_id'],
                $_SESSION['role'],
                'Updated SK Chairman details',
                'User',
                $chairmanId,
                ''
            );
        } catch (Exception $e) {
            $message = 'Error updating SK Chairman status: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_chairman'])) {
    // Prevent duplicate submissions using server-side form nonce
    if (!consumeFormNonce($_POST['form_nonce'] ?? '')) {
        $message = 'This form has already been submitted or the session expired. Please refresh and try again.';
        $messageType = 'error';
    } else {
        try {
            $username = trim($_POST['username']);
            $email = trim($_POST['email']);
            $fullname = trim($_POST['fullname']);
            $barangay = trim($_POST['barangay']);
            $officialPosition = trim((string) ($_POST['official_position'] ?? ''));
            $termStart = trim((string) ($_POST['term_start'] ?? ''));
            $termEnd = trim((string) ($_POST['term_end'] ?? ''));
            $officeContact = trim((string) ($_POST['office_contact'] ?? ''));

            foreach (['Term start' => $termStart, 'Term end' => $termEnd] as $label => $termDate) {
                if ($termDate === '') {
                    continue;
                }
                $date = DateTimeImmutable::createFromFormat('!Y-m-d', $termDate);
                $dateErrors = DateTimeImmutable::getLastErrors();
                if (!$date
                    || $date->format('Y-m-d') !== $termDate
                    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))) {
                    throw new Exception("Enter a valid {$label} date.");
                }
            }
            if (strlen($officialPosition) > 150 || strlen($officeContact) > 50) {
                throw new Exception('Position or office contact exceeds the allowed length.');
            }
            if ($termStart !== '' && $termEnd !== '' && $termStart > $termEnd) {
                throw new Exception('The term end date must be on or after the term start date.');
            }

            // CHECK: Prevent duplicate SK Chairman per barangay
            $existingChairman = $database->fetchOne(
                "SELECT id FROM users WHERE role = 'sk_chairman' AND barangay = ? AND status != 'Deleted' LIMIT 1",
                [$barangay],
                "s"
            );
            if ($existingChairman) {
                throw new Exception("A SK Chairman is already assigned to Barangay " . htmlspecialchars($barangay) . ". Please deactivate or delete the existing chairman first.");
            }

            $userModel->ensureAccountProfileSchema();
            $result = $userModel->createUser([
                'username' => $username,
                'email' => $email,
                'fullname' => $fullname,
                'role' => 'sk_chairman',
                'status' => 'Active',
                'barangay' => $barangay,
                'temp_password_required' => 1,
                'created_by' => $_SESSION['user_id'],
                'role_profile' => [
                    'official_position' => $officialPosition,
                    'term_start' => $termStart,
                    'term_end' => $termEnd,
                    'office_contact' => $officeContact,
                ],
            ]);

            if ($result['success']) {
                $newChairmanPassword = $result['password'] ?? null;
                $message = 'SK Chairman account created successfully.';
                $messageType = 'success';

                $createdId = $result['id'] ?? $result['user_id'] ?? null;

                // 1. Create a system notification for the new SK Chairman
                $notifObj = new Notification($database);
                $notifObj->sendToUser(
                    $createdId,
                    'Account Created',
                    "Welcome to the Youth Profiling System! Your SK Chairman account has been created by the LYDO. Your temporary password is: $newChairmanPassword. Please change it on your first login.",
                    'System',
                    $_SESSION['user_id']
                );

                // 2. Send welcome email with login credentials
                try {
                    require_once __DIR__ . '/../Classes/EmailService.php';
                    $emailService = new EmailService($database);
                    $emailBody = "
                    <h3>Welcome to the Municipal Youth Profiling System</h3>
                    <p>Hello <strong>" . htmlspecialchars($fullname) . "</strong>,</p>
                    <p>Your SK Chairman account for Barangay <strong>" . htmlspecialchars($barangay) . "</strong> has been created by the LYDO.</p>
                    <p>Here are your temporary credentials to log in:</p>
                    <ul>
                        <li><strong>Username:</strong> " . htmlspecialchars($username) . "</li>
                        <li><strong>Temporary Password:</strong> " . htmlspecialchars($newChairmanPassword) . "</li>
                    </ul>
                    <p>Please log in and change your password to continue using the system.</p>
                ";
                    $emailService->send($email, 'SK Chairman Account Created', $emailBody);
                } catch (Exception $ex) {
                    // Silently log or capture email delivery error so it doesn't block the UI
                    $message .= ' (Email notification could not be sent)';
                }

                $auditLog->logAction(
                    $_SESSION['user_id'],
                    $_SESSION['role'],
                    'Created SK Chairman account',
                    'User',
                    $createdId,
                    json_encode(['username' => $username, 'barangay' => $barangay])
                );
            } else {
                $message = $result['message'];
                $messageType = 'error';
            }
        } catch (Exception $e) {
            $message = 'Error: ' . $e->getMessage();
            $messageType = 'error';
        }
    }
}


$editId = isset($_GET['edit_id']) ? intval($_GET['edit_id']) : 0;
$editChairman = $editId > 0 ? $database->fetchOne("SELECT * FROM users WHERE id = ? AND role = 'sk_chairman'", [$editId], 'i') : null;
?>

<?php require_once __DIR__ . '/../includes/header.php'; ?>

<div class="mb-10">
    <nav class="flex items-center gap-2 text-xs font-semibold text-slate-600 tracking-wider uppercase mb-4">
        <span>Administration</span>
        <span class="material-symbols-outlined text-[14px]">chevron_right</span>
        <span class="text-blue-900 font-bold">SK Chairmen</span>
    </nav>
    <div class="flex flex-col md:flex-row md:items-end md:justify-between gap-4">
        <div>
            <h1 class="text-3xl font-extrabold text-slate-900 dark:text-white tracking-tight">Manage SK Chairmen</h1>
            <p class="text-slate-600 dark:text-slate-400 mt-2 max-w-2xl">Create, update, and remove SK Chairman accounts for barangay-level youth verification.</p>
        </div>
        <div class="inline-flex items-center gap-2 rounded-full bg-blue-50 dark:bg-blue-900/20 px-4 py-2 text-sm font-bold text-blue-800 dark:text-blue-300">
            <span class="material-symbols-outlined text-base">groups</span><span id="chairmenCount">...</span> chairmen
        </div>
    </div>
</div>

<?php if ($message): ?>
    <div class="mb-6 p-4 <?php echo $messageType === 'error' ? 'bg-red-50 border border-red-200' : 'bg-green-50 border border-green-200'; ?> rounded-xl">
        <p class="<?php echo $messageType === 'error' ? 'text-red-800' : 'text-green-800'; ?> flex items-center gap-2">
            <span class="material-symbols-outlined text-base"><?php echo $messageType === 'error' ? 'error' : 'check_circle'; ?></span>
            <?php echo htmlspecialchars($message); ?>
        </p>
    </div>
<?php endif; ?>

<?php if ($newChairmanPassword): ?>
    <div class="mb-6 p-4 bg-blue-50 border border-blue-200 rounded-xl">
        <p class="text-sm font-semibold text-blue-900">Temporary password generated:</p>
        <p class="mt-2 text-xl font-bold text-slate-900 bg-slate-100 p-3 rounded-xl break-all"><?php echo htmlspecialchars($newChairmanPassword); ?></p>
        <p class="mt-2 text-xs text-slate-500">Share this temporary password with the SK Chairman. They will be prompted to reset it on first login.</p>
    </div>
<?php endif; ?>

<div class="grid grid-cols-1 xl:grid-cols-[1fr_420px] gap-8">
    <div class="space-y-6">
        <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
            <h2 class="text-xl font-bold text-slate-900 dark:text-white mb-4">New SK Chairman Account</h2>
            <form method="POST" class="space-y-6">
                <input type="hidden" name="create_chairman" value="1">
                <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
                <div>
                    <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Full Name</label>
                    <input name="fullname" required class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="Juan dela Cruz">
                </div>
                <div>
                    <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Username</label>
                    <input name="username" required class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="skchairman01">
                </div>
                <div>
                    <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Email Address</label>
                    <input type="email" name="email" required class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="chairman@example.com">
                </div>
                <div>
                    <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Assigned Barangay</label>
                    <select name="barangay" required class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white">
                        <option value="">Select Barangay</option>
                        <?php foreach ($barangays as $barangay): ?>
                            <option value="<?php echo htmlspecialchars($barangay); ?>"><?php echo htmlspecialchars($barangay); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Official Position</label>
                    <input name="official_position" maxlength="150" class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="e.g. SK Chairperson">
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Term Start</label>
                        <input type="date" name="term_start" class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">Term End</label>
                        <input type="date" name="term_end" class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white">
                    </div>
                </div>
                <div>
                    <label class="text-sm font-semibold text-slate-700 dark:text-slate-300">SK Office Contact</label>
                    <input type="tel" name="office_contact" maxlength="50" class="w-full mt-2 rounded-2xl border border-slate-200 dark:border-slate-700 bg-slate-100 dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white" placeholder="Optional office phone number">
                </div>
                <button type="submit" class="inline-flex items-center justify-center rounded-2xl bg-blue-900 text-white py-3 px-6 text-sm font-semibold hover:bg-blue-800 transition">Create SK Chairman</button>
            </form>
        </div>

        <div class="bg-white dark:bg-slate-800 rounded-3xl shadow-sm border border-slate-200 dark:border-slate-700 p-8">
            <h2 class="text-xl font-bold text-slate-900 dark:text-white mb-4">Current SK Chairmen</h2>
            <div class="overflow-x-auto">
    <table class="responsive-table w-full text-left text-sm text-slate-700 dark:text-slate-300">
        <thead>
            <tr>
                <th class="px-4 py-3 font-semibold uppercase">Name</th>
                <th class="px-4 py-3 font-semibold uppercase">Username</th>
                <th class="px-4 py-3 font-semibold uppercase">Barangay</th>
                <th class="px-4 py-3 font-semibold uppercase">Status</th>
                <th class="px-4 py-3 font-semibold uppercase">Created</th>
                <th class="px-4 py-3 font-semibold uppercase text-right">Actions</th>
            </tr>
        </thead>
        <tbody id="chairmenTableBody">
            <?php for ($i=0; $i<3; $i++): ?>
                <tr class="border-t border-slate-200 dark:border-slate-700">
                    <td class="px-4 py-4"><div class="skeleton-pulse h-4 w-32 rounded"></div></td>
                    <td class="px-4 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                    <td class="px-4 py-4"><div class="skeleton-pulse h-4 w-24 rounded"></div></td>
                    <td class="px-4 py-4"><div class="skeleton-pulse h-6 w-16 rounded-full"></div></td>
                    <td class="px-4 py-4"><div class="skeleton-pulse h-4 w-20 rounded"></div></td>
                    <td class="px-4 py-4 text-right"><div class="skeleton-pulse h-8 w-24 rounded float-right"></div></td>
                </tr>
            <?php endfor; ?>
        </tbody>
    </table>
</div>
        </div>
    </div>
</div>

<div id="editChairmanModal" class="fixed inset-0 z-[80] hidden items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="editChairmanTitle">
    <div class="w-full max-w-2xl rounded-3xl bg-white dark:bg-slate-800 shadow-2xl border border-slate-200 dark:border-slate-700 overflow-hidden">
        <div class="flex items-start justify-between gap-4 border-b border-slate-200 dark:border-slate-700 px-6 py-5">
            <div>
                <h2 id="editChairmanTitle" class="text-xl font-bold text-slate-900 dark:text-white">Edit SK Chairman</h2>
                <p class="text-sm text-slate-600 dark:text-slate-400 mt-1">Update account details and barangay assignment.</p>
            </div>
            <button type="button" id="closeEditChairman" class="text-slate-500 hover:text-slate-900 dark:hover:text-white" title="Close edit dialog"><span class="material-symbols-outlined">close</span></button>
        </div>
        <form method="POST" class="grid grid-cols-1 md:grid-cols-2 gap-4 p-6">
            <input type="hidden" name="edit_chairman" value="1">
            <input type="hidden" name="chairman_id" id="editChairmanId">
            <input type="hidden" name="form_nonce" value="<?php echo htmlspecialchars(getFormNonce()); ?>">
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editFullname">Full Name</label><input id="editFullname" name="fullname" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editUsername">Username</label><input id="editUsername" name="username" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editEmail">Email Address</label><input id="editEmail" type="email" name="email" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"></div>
            <div><label class="text-sm font-semibold text-slate-700 dark:text-slate-300" for="editBarangay">Assigned Barangay</label><select id="editBarangay" name="barangay" required class="w-full mt-2 rounded-xl border border-slate-200 dark:border-slate-600 bg-white dark:bg-slate-700 py-3 px-4 text-sm text-slate-900 dark:text-white"><?php foreach ($barangays as $barangay): ?><option value="<?php echo htmlspecialchars($barangay); ?>"><?php echo htmlspecialchars($barangay); ?></option><?php endforeach; ?></select></div>
            <div class="md:col-span-2 flex justify-end gap-3 pt-2"><button type="button" id="cancelEditChairman" class="rounded-xl bg-slate-100 dark:bg-slate-700 text-slate-700 dark:text-slate-200 py-3 px-6 text-sm font-semibold">Cancel</button><button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-blue-900 text-white py-3 px-6 text-sm font-semibold hover:bg-blue-800"><span class="material-symbols-outlined text-base">save</span>Save Details</button></div>
        </form>
    </div>
</div>

<script>
    const editChairmanModal = document.getElementById('editChairmanModal');
    const closeEditChairman = () => editChairmanModal?.classList.replace('flex', 'hidden');
    document.querySelectorAll('.edit-chairman-btn').forEach(button => {
        button.addEventListener('click', () => {
            document.getElementById('editChairmanId').value = button.dataset.id;
            document.getElementById('editFullname').value = button.dataset.fullname;
            document.getElementById('editUsername').value = button.dataset.username;
            document.getElementById('editEmail').value = button.dataset.email;
            document.getElementById('editBarangay').value = button.dataset.barangay;
            editChairmanModal.classList.replace('hidden', 'flex');
            document.getElementById('editFullname').focus();
        });
    });
    document.getElementById('closeEditChairman')?.addEventListener('click', closeEditChairman);
    document.getElementById('cancelEditChairman')?.addEventListener('click', closeEditChairman);
    editChairmanModal?.addEventListener('click', event => {
        if (event.target === editChairmanModal) closeEditChairman();
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') closeEditChairman();
    });
</script>


<script>
(function() {
    function loadChairmen() {
        fetch(`../api/get_system_data.php?view=sk_chairmen`)
            .then(r => r.json())
            .then(res => {
                const tbody = document.getElementById('chairmenTableBody');
                if (!res.success || !res.sk_chairmen || res.sk_chairmen.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="6" class="px-4 py-8 text-center text-slate-500">No SK Chairman accounts have been created yet.</td></tr>`;
                    document.getElementById('chairmenCount').textContent = '0';
                    return;
                }
                
                document.getElementById('chairmenCount').textContent = res.sk_chairmen.length;
                const nonce = document.querySelector('input[name="form_nonce"]')?.value || '<?php echo htmlspecialchars(getFormNonce()); ?>';
                
                tbody.innerHTML = res.sk_chairmen.map(chairman => {
                    const statusClass = chairman.status === 'Active' ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800';
                    
                    return `
                    <tr class="border-t border-slate-200 dark:border-slate-700">
                        <td data-label="Name" class="px-4 py-4 font-semibold text-slate-900 dark:text-white">${chairman.fullname}</td>
                        <td data-label="Username" class="px-4 py-4">${chairman.username}</td>
                        <td data-label="Barangay" class="px-4 py-4">${chairman.barangay || 'N/A'}</td>
                        <td data-label="Status" class="px-4 py-4"><span class="px-3 py-1 rounded-full text-xs font-semibold ${statusClass}">${chairman.status}</span></td>
                        <td data-label="Created" class="px-4 py-4 text-xs text-slate-500">${chairman.created_at || '-'}</td>
                        <td data-label="Actions" class="table-actions px-4 py-4 text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <button type="button" onclick="openEditChairman(${chairman.id}, '${chairman.fullname.replace(/'/g, "\'")}', '${chairman.username.replace(/'/g, "\'")}', '${(chairman.email || '').replace(/'/g, "\'")}', '${(chairman.barangay || '').replace(/'/g, "\'")}')" class="inline-flex items-center gap-1.5 text-xs px-3 py-2 rounded-lg bg-blue-100 hover:bg-blue-200 text-blue-800 font-semibold transition"><span class="material-symbols-outlined text-base">edit</span>Edit</button>
                                <form method="POST" class="inline-block" data-confirm="Permanently delete this SK Chairman account? This cannot be undone.">
                                    <input type="hidden" name="form_nonce" value="${nonce}">
                                    <input type="hidden" name="delete_chairman" value="1">
                                    <input type="hidden" name="chairman_id" value="${chairman.id}">
                                    <button type="submit" class="inline-flex items-center gap-1.5 text-xs px-3 py-2 rounded-lg bg-red-100 hover:bg-red-200 text-red-800 font-semibold transition"><span class="material-symbols-outlined text-base">delete</span>Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>`;
                }).join('');
            });
    }
    
    window.openEditChairman = function(id, fullname, username, email, barangay) {
        document.getElementById('editChairmanId').value = id;
        document.getElementById('editFullname').value = fullname;
        document.getElementById('editUsername').value = username;
        document.getElementById('editEmail').value = email;
        document.getElementById('editBarangay').value = barangay;
        document.getElementById('editChairmanModal').classList.replace('hidden', 'flex');
        document.getElementById('editFullname').focus();
    };
    
    loadChairmen();
})();
</script>
<style>
.skeleton-pulse { background: linear-gradient(90deg,#e2e8f0 25%,#f1f5f9 50%,#e2e8f0 75%); background-size: 200% 100%; animation: skeleton-shimmer 1.4s ease-in-out infinite; display: block; }
.dark .skeleton-pulse { background: linear-gradient(90deg,#1e293b 25%,#334155 50%,#1e293b 75%); background-size: 200% 100%; }
@keyframes skeleton-shimmer{0%{background-position:200% 0}100%{background-position:-200% 0}}
</style>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>