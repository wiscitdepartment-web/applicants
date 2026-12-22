<?php
declare(strict_types=1);

require __DIR__ . '/bootstrap.php';
start_app_session();

$errors = [];
$values = [
    'applicant_name' => '',
    'current_address' => '',
    'date_of_birth' => '',
    'phone' => '',
    'email' => '',
    'position' => '',
    'software_proficiency' => '',
    'educational_attainment' => '',
    'year_graduated' => '',
    'years_of_experience' => '',
    'willing_deploy' => '',
    'licenses_certificates' => '',
    'prc_tesda_number' => '',
];
$success = !empty($_SESSION['submission_received']);
unset($_SESSION['submission_received']);

$uploads = [
    'photo' => ['2×2 picture', ['jpg', 'jpeg', 'png'], ['image/jpeg', 'image/png']],
    'tor' => ['Transcript of Record (TOR)', ['pdf'], ['application/pdf']],
    'cv' => ['CV / Resume / Biodata', ['pdf'], ['application/pdf']],
];
$uploadPaths = ['photo' => null, 'tor' => null, 'cv' => null];
$fileIds = ['photo' => '', 'tor' => '', 'cv' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($values as $field => $default) {
        $values[$field] = isset($_POST[$field]) && is_string($_POST[$field])
            ? trim($_POST[$field])
            : $default;
    }
    foreach ($fileIds as $field => $default) {
        $postedFileId = filter_var($_POST[$field . '_file_id'] ?? null, FILTER_VALIDATE_INT);
        $fileIds[$field] = $postedFileId ? (string) $postedFileId : $default;
    }

    if (!csrf_is_valid()) {
        $errors[] = 'Your form session expired. Please refresh the page and try again.';
    }

    if ($values['applicant_name'] === '' || strlen($values['applicant_name']) > 120) {
        $errors[] = 'Enter your full name (up to 120 characters).';
    }
    if ($values['current_address'] === '' || strlen($values['current_address']) > 255) {
        $errors[] = 'Enter your current address (up to 255 characters).';
    }

    $age = null;
    $birthDate = DateTimeImmutable::createFromFormat('!Y-m-d', $values['date_of_birth']);
    if (!$birthDate || $birthDate->format('Y-m-d') !== $values['date_of_birth']) {
        $errors[] = 'Enter a valid date of birth.';
    } else {
        $age = $birthDate->diff(new DateTimeImmutable('today'))->y;
        if ($age < 15 || $age > 100) {
            $errors[] = 'Enter a valid date of birth.';
            $age = null;
        }
    }

    if ($values['phone'] === '' || strlen($values['phone']) > 40) {
        $errors[] = 'Enter your contact number (up to 40 characters).';
    }
    if (!filter_var($values['email'], FILTER_VALIDATE_EMAIL) || strlen($values['email']) > 254) {
        $errors[] = 'Enter a valid email address.';
    }
    if ($values['position'] === '' || strlen($values['position']) > 160) {
        $errors[] = 'Enter the position you are applying for (up to 160 characters).';
    }
    if ($values['software_proficiency'] === '' || strlen($values['software_proficiency']) > 5000) {
        $errors[] = 'Enter your software proficiency (up to 5,000 characters).';
    }
    if (!in_array($values['educational_attainment'], applicant_education_levels(), true)) {
        $errors[] = 'Select your highest educational attainment.';
    }
    if ($values['year_graduated'] === '' || strlen($values['year_graduated']) > 20) {
        $errors[] = 'Enter the year you graduated or last attended (up to 20 characters).';
    }
    if (!is_numeric($values['years_of_experience']) || (float) $values['years_of_experience'] < 0 || (float) $values['years_of_experience'] > 60) {
        $errors[] = 'Enter your total years of experience (0–60).';
    }
    if (!in_array($values['willing_deploy'], ['Yes', 'No'], true)) {
        $errors[] = 'Select whether you are willing to be deployed outside your home province.';
    }
    if ($values['licenses_certificates'] === '' || strlen($values['licenses_certificates']) > 5000) {
        $errors[] = 'List your professional licenses & certificates held (up to 5,000 characters; write "None" if you have none).';
    }
    if ($values['prc_tesda_number'] === '' || strlen($values['prc_tesda_number']) > 60) {
        $errors[] = 'Enter your PRC or TESDA license number, or enter N/A if you do not have one (up to 60 characters).';
    }

    // Quietly discard automated submissions that fill the hidden honeypot field.
    $isBot = !empty($_POST['website']);

    if (!$errors && !$isBot) {
        foreach ($uploads as $field => $config) {
            $postedFileId = filter_var($_POST[$field . '_file_id'] ?? null, FILTER_VALIDATE_INT);
            if ($postedFileId) {
                $result = resolve_application_file($postedFileId, $field, $config[1], $config[2]);
            } else {
                $result = store_application_upload($field, $config[1], $config[2]);
            }

            if (!$result['ok']) {
                $errors[] = $result['error'] === 'missing'
                    ? 'Upload your ' . $config[0] . '.'
                    : 'Your ' . $config[0] . ' ' . ($result['error'] === 'size' ? 'must be 5 MB or smaller.' : 'must be a valid ' . $config[0] . ' file.');
            } else {
                $uploadPaths[$field] = $result['path'];
                $fileId = application_file_id_from_path((string) $result['path']);
                $fileIds[$field] = $fileId ? (string) $fileId : '';
            }
        }
    }

    if (!$errors) {
        try {
            $statement = get_database()->prepare(
                'INSERT INTO submissions
                    (applicant_name, email, phone, position, current_address, date_of_birth, age,
                     software_proficiency, educational_attainment, year_graduated, years_of_experience,
                     willing_deploy, licenses_certificates, prc_tesda_number, photo_path, tor_path, cv_path, status)
                 VALUES
                    (:applicant_name, :email, :phone, :position, :current_address, :date_of_birth, :age,
                     :software_proficiency, :educational_attainment, :year_graduated, :years_of_experience,
                     :willing_deploy, :licenses_certificates, :prc_tesda_number, :photo_path, :tor_path, :cv_path, :status)'
            );
            $database = get_database();
            $statement->execute([
                ':applicant_name' => $values['applicant_name'],
                ':email' => $values['email'],
                ':phone' => $values['phone'],
                ':position' => $values['position'],
                ':current_address' => $values['current_address'],
                ':date_of_birth' => $values['date_of_birth'],
                ':age' => $age,
                ':software_proficiency' => $values['software_proficiency'],
                ':educational_attainment' => $values['educational_attainment'],
                ':year_graduated' => $values['year_graduated'],
                ':years_of_experience' => $values['years_of_experience'],
                ':willing_deploy' => $values['willing_deploy'],
                ':licenses_certificates' => $values['licenses_certificates'],
                ':prc_tesda_number' => $values['prc_tesda_number'] !== '' ? $values['prc_tesda_number'] : null,
                ':photo_path' => $uploadPaths['photo'],
                ':tor_path' => $uploadPaths['tor'],
                ':cv_path' => $uploadPaths['cv'],
                ':status' => 'Pending',
            ]);

            attach_application_files($uploadPaths, (int) $database->lastInsertId());
            $_SESSION['submission_received'] = true;
            header('Location: index.php');
            exit;
        } catch (PDOException $exception) {
            error_log('Applicant submission failed: ' . $exception->getMessage());
            $errors[] = 'We could not save your application right now. Please try again later.';
        }
    }
}

$token = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Apply to join us | Warlen Industrial Sales Corporation</title>
    <link rel="icon" type="image/png" href="logo.png">
    <link rel="stylesheet" href="style.css">
</head>
<body>
<main class="page-shell">
    <header class="site-header">
        <a class="brand" href="index.php" aria-label="Warlen Industrial Sales Corporation home">
            <img class="brand-logo" src="logo.png" alt="Warlen Industrial Sales Corporation logo" width="34" height="34">
            <span><strong>Warlen Industrial</strong> <strong>Sales Corporation</strong></span>
        </a>
        <span class="header-note">Careers · Application portal</span>
    </header>

    <section class="hero">
        <div class="hero-copy">
            <p class="eyebrow">Careers at Warlen</p>
            <h1>A new opportunity starts here</h1>
            <p class="hero-description">Tell us a little about yourself and the role you’re interested in. Our hiring team will review your application and reach out by email.</p>
            <div class="trust-note">No account needed. Your application goes directly to our hiring team.</div>
        </div>
        <div class="hero-decoration" aria-hidden="true"></div>
    </section>

    <section class="form-card" aria-labelledby="form-title">
        <div class="form-heading">
            <div>
                <p class="eyebrow">Your application</p>
                <h2 id="form-title">Let’s get to know you</h2>
            </div>
            <span class="required-note"><span aria-hidden="true">*</span> Required fields</span>
        </div>

        <?php if ($success): ?>
            <div class="notice notice-success" role="status">
                <span class="notice-icon" aria-hidden="true">✓</span>
                <div><strong>Application received!</strong><br>Thank you for your interest. Our team will be in touch if there’s a match.</div>
            </div>
        <?php endif; ?>

        <?php if ($errors): ?>
            <div class="notice notice-error" role="alert">
                <strong>Please check the following:</strong>
                <ul><?php foreach ($errors as $error): ?><li><?= escape_html($error) ?></li><?php endforeach; ?></ul>
            </div>
        <?php endif; ?>

        <noscript><div class="notice notice-error" role="alert">JavaScript is required to upload documents on this form.</div></noscript>
        <form method="post" action="index.php" enctype="multipart/form-data" class="application-form" id="application-form">
            <input type="hidden" name="csrf_token" value="<?= escape_html($token) ?>">
            <input type="hidden" name="photo_file_id" id="photo_file_id" value="<?= escape_html($fileIds['photo']) ?>">
            <input type="hidden" name="tor_file_id" id="tor_file_id" value="<?= escape_html($fileIds['tor']) ?>">
            <input type="hidden" name="cv_file_id" id="cv_file_id" value="<?= escape_html($fileIds['cv']) ?>">
            <div class="honeypot" aria-hidden="true"><label for="website">Leave this field empty</label><input id="website" name="website" type="text" tabindex="-1" autocomplete="off"></div>

            <div class="form-grid">
                <div class="field">
                    <label for="applicant_name">Full name <span>*</span></label>
                    <input id="applicant_name" name="applicant_name" type="text" maxlength="120" autocomplete="name" placeholder="e.g. Jordan Lee" value="<?= escape_html($values['applicant_name']) ?>" required>
                </div>
                <div class="field">
                    <label for="current_address">Current address <span>*</span></label>
                    <input id="current_address" name="current_address" type="text" maxlength="255" autocomplete="street-address" placeholder="House no., street, barangay, city, province" value="<?= escape_html($values['current_address']) ?>" required>
                </div>
                <div class="field">
                    <label for="date_of_birth">Date of birth <span>*</span></label>
                    <input id="date_of_birth" name="date_of_birth" type="date" value="<?= escape_html($values['date_of_birth']) ?>" required>
                </div>
                <div class="field">
                    <label for="age">Age</label>
                    <input id="age" name="age" type="text" readonly tabindex="-1" placeholder="Auto-calculated" value="">
                    <span class="field-hint">Calculated automatically from your date of birth.</span>
                </div>
                <div class="field">
                    <label for="phone">Contact number <span>*</span></label>
                    <input id="phone" name="phone" type="tel" maxlength="40" autocomplete="tel" placeholder="e.g. 0917 123 4567" value="<?= escape_html($values['phone']) ?>" required>
                </div>
                <div class="field">
                    <label for="email">Email address <span>*</span></label>
                    <input id="email" name="email" type="email" maxlength="254" autocomplete="email" placeholder="you@example.com" value="<?= escape_html($values['email']) ?>" required>
                </div>
                <div class="field field-full">
                    <label for="position">What position are you applying for? <span>*</span></label>
                    <input id="position" name="position" type="text" maxlength="160" placeholder="e.g. Civil Engineer" value="<?= escape_html($values['position']) ?>" required>
                </div>
                <div class="field field-full">
                    <label for="software_proficiency">Software proficiency <span>*</span></label>
                    <textarea id="software_proficiency" name="software_proficiency" rows="4" maxlength="5000" placeholder="List the software and tools you can use (e.g. Microsoft Office, Excel, QuickBooks, AutoCAD, SPSS…)" required><?= escape_html($values['software_proficiency']) ?></textarea>
                </div>
                <div class="field">
                    <label for="educational_attainment">Highest educational attainment <span>*</span></label>
                    <select id="educational_attainment" name="educational_attainment" required>
                        <option value="">Choose one</option>
                        <?php foreach (applicant_education_levels() as $level): ?>
                            <option value="<?= escape_html($level) ?>" <?= $values['educational_attainment'] === $level ? 'selected' : '' ?>><?= escape_html($level) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="year_graduated">Year graduated / last attended <span>*</span></label>
                    <input id="year_graduated" name="year_graduated" type="text" maxlength="20" placeholder="e.g. 2021" value="<?= escape_html($values['year_graduated']) ?>" required>
                </div>
                <div class="field">
                    <label for="years_of_experience">Total years of experience <span>*</span></label>
                    <input id="years_of_experience" name="years_of_experience" type="number" min="0" max="60" step="0.5" placeholder="e.g. 3.5" value="<?= escape_html($values['years_of_experience']) ?>" required>
                </div>
                <div class="field">
                    <label for="willing_deploy">Willing to be assigned or deployed to project sites outside your home province? <span>*</span></label>
                    <select id="willing_deploy" name="willing_deploy" required>
                        <option value="">Choose one</option>
                        <option value="Yes" <?= $values['willing_deploy'] === 'Yes' ? 'selected' : '' ?>>Yes</option>
                        <option value="No" <?= $values['willing_deploy'] === 'No' ? 'selected' : '' ?>>No</option>
                    </select>
                </div>
                <div class="field field-full">
                    <label for="licenses_certificates">Professional licenses &amp; certificates held <span>*</span></label>
                    <textarea id="licenses_certificates" name="licenses_certificates" rows="4" maxlength="5000" placeholder="List your licenses and certificates (write “None” if you have none)" required><?= escape_html($values['licenses_certificates']) ?></textarea>
                </div>
                <div class="field">
                    <label for="prc_tesda_number">PRC or TESDA license number <span>*</span></label>
                    <input id="prc_tesda_number" name="prc_tesda_number" type="text" maxlength="60" placeholder="Enter your number, or N/A if you do not have one" value="<?= escape_html($values['prc_tesda_number']) ?>" required>
                </div>
                <div class="field">
                    <label for="photo">Insert your image (2×2 picture) <span>*</span></label>
                    <div class="file-upload-wrapper">
                        <input id="photo" name="photo" type="file" accept=".jpg,.jpeg,.png,image/jpeg,image/png" required class="file-input" data-label="2×2 picture">
                        <label for="photo" class="file-upload-label">
                            <span class="file-upload-icon" aria-hidden="true">↑</span>
                            <span class="file-upload-text">
                                <span class="primary">Choose a file or drag it here</span>
                                <span class="secondary">JPG or PNG, 5 MB max</span>
                            </span>
                        </label>
                        <div class="file-upload-name" id="photo-name"></div>
                    </div>
                    <span class="field-hint">Please ensure it's a clear 2×2 ID photo.</span>
                </div>
                <div class="field">
                    <label for="tor">Upload your transcript of record (TOR) <span>*</span></label>
                    <div class="file-upload-wrapper">
                        <input id="tor" name="tor" type="file" accept=".pdf,application/pdf" required class="file-input" data-label="Transcript of Record">
                        <label for="tor" class="file-upload-label">
                            <span class="file-upload-icon" aria-hidden="true">↑</span>
                            <span class="file-upload-text">
                                <span class="primary">Choose a file or drag it here</span>
                                <span class="secondary">PDF only, 5 MB max</span>
                            </span>
                        </label>
                        <div class="file-upload-name" id="tor-name"></div>
                    </div>
                    <span class="field-hint">Official TOR from your school.</span>
                </div>
                <div class="field field-full">
                    <label for="cv">Upload your CV / Resume / Biodata <span>*</span></label>
                    <div class="file-upload-wrapper">
                        <input id="cv" name="cv" type="file" accept=".pdf,application/pdf" required class="file-input" data-label="CV / Resume">
                        <label for="cv" class="file-upload-label">
                            <span class="file-upload-icon" aria-hidden="true">↑</span>
                            <span class="file-upload-text">
                                <span class="primary">Choose a file or drag it here</span>
                                <span class="secondary">PDF only, 5 MB max</span>
                            </span>
                        </label>
                        <div class="file-upload-name" id="cv-name"></div>
                    </div>
                    <span class="field-hint">Include your work experience and education.</span>
                </div>
            </div>

            <div class="form-footer">
                <p>Your information will only be used to review your application.</p>
                <button class="button button-primary" type="submit" id="submit-application">Submit application <span aria-hidden="true">→</span></button>
            </div>
        </form>
    </section>

    <footer class="site-footer"><span>Warlen Industrial Sales Corporation</span><a href="admin.php">Hiring team</a></footer>
</main>
<script>
(function () {
    var dob = document.getElementById('date_of_birth');
    var age = document.getElementById('age');
    if (dob && age) {
        function calculateAge() {
            age.value = '';
            if (!dob.value) return;
            var birth = new Date(dob.value + 'T00:00:00');
            if (isNaN(birth.getTime())) return;
            var today = new Date();
            var years = today.getFullYear() - birth.getFullYear();
            var months = today.getMonth() - birth.getMonth();
            if (months < 0 || (months === 0 && today.getDate() < birth.getDate())) years--;
            if (years >= 0) age.value = years;
        }
        dob.addEventListener('input', calculateAge);
        dob.addEventListener('change', calculateAge);
    }

    document.querySelectorAll('.file-input').forEach(function(input) {
        var wrapper = input.closest('.file-upload-wrapper');
        var label = wrapper.querySelector('.file-upload-label');
        var nameDisplay = wrapper.querySelector('.file-upload-name');
        var hidden = document.getElementById(input.id + '_file_id');

        function updateUI() {
            if (input.files && input.files.length > 0) {
                nameDisplay.textContent = '✓ ' + input.files[0].name;
                label.classList.add('has-file');
                if (hidden) hidden.value = '';
            } else if (hidden && hidden.value) {
                nameDisplay.textContent = '✓ Document already uploaded';
                label.classList.add('has-file');
            } else {
                nameDisplay.textContent = '';
                label.classList.remove('has-file');
            }
        }

        input.addEventListener('change', updateUI);
        updateUI();

        label.addEventListener('dragover', function(e) {
            e.preventDefault();
            label.classList.add('dragover');
        });
        label.addEventListener('dragleave', function(e) {
            e.preventDefault();
            label.classList.remove('dragover');
        });
        label.addEventListener('drop', function(e) {
            e.preventDefault();
            label.classList.remove('dragover');
            if (e.dataTransfer.files.length > 0) {
                input.files = e.dataTransfer.files;
                updateUI();
            }
        });
    });

    var form = document.getElementById('application-form');
    var submitButton = document.getElementById('submit-application');
    var chunkSize = 1024 * 1024;
    var fields = ['photo', 'tor', 'cv'];
    var submitting = false;

    function randomId() {
        var bytes = new Uint8Array(16);
        crypto.getRandomValues(bytes);
        return Array.from(bytes, function (b) { return b.toString(16).padStart(2, '0'); }).join('');
    }

    async function uploadField(field) {
        var input = document.getElementById(field);
        var hidden = document.getElementById(field + '_file_id');
        if (hidden && hidden.value && (!input.files || input.files.length === 0)) {
            return hidden.value;
        }
        if (!input.files || input.files.length === 0) {
            throw new Error('Please attach every required document.');
        }

        var file = input.files[0];
        var totalChunks = Math.max(1, Math.ceil(file.size / chunkSize));
        var uploadId = randomId();
        var token = form.querySelector('[name="csrf_token"]').value;
        var fileId = null;

        for (var index = 0; index < totalChunks; index++) {
            var chunk = file.slice(index * chunkSize, (index + 1) * chunkSize);
            var body = new FormData();
            body.append('csrf_token', token);
            body.append('field', field);
            body.append('upload_id', uploadId);
            body.append('chunk_index', String(index));
            body.append('total_chunks', String(totalChunks));
            body.append('original_name', file.name);
            body.append('chunk', chunk, file.name);

            var response = await fetch('upload.php', { method: 'POST', body: body, credentials: 'same-origin' });
            var payload = {};
            try {
                payload = await response.json();
            } catch (parseError) {
                throw new Error('Your documents could not be uploaded. Please try again.');
            }
            if (!response.ok || !payload.ok) {
                throw new Error('Your ' + (input.getAttribute('data-label') || field) + ' could not be uploaded. Use a valid file up to 5 MB.');
            }
            if (payload.complete) fileId = payload.file_id;
        }

        if (!fileId) {
            throw new Error('Your documents could not be uploaded. Please try again.');
        }
        hidden.value = String(fileId);
        input.value = '';
        return hidden.value;
    }

    if (form) {
        form.addEventListener('submit', function (event) {
            if (submitting) return;
            event.preventDefault();
            submitting = true;
            if (submitButton) {
                submitButton.disabled = true;
                submitButton.textContent = 'Uploading documents…';
            }

            (async function () {
                for (var i = 0; i < fields.length; i++) {
                    if (submitButton) submitButton.textContent = 'Uploading documents (' + (i + 1) + '/' + fields.length + ')…';
                    await uploadField(fields[i]);
                }
                fields.forEach(function (field) {
                    var input = document.getElementById(field);
                    if (input) input.removeAttribute('required');
                });
                if (submitButton) submitButton.textContent = 'Submitting…';
                form.submit();
            })().catch(function (error) {
                submitting = false;
                if (submitButton) {
                    submitButton.disabled = false;
                    submitButton.innerHTML = 'Submit application <span aria-hidden="true">→</span>';
                }
                alert(error.message || 'Upload failed. Please try again.');
            });
        });
    }
})();
</script>
</body>
</html>
