<?php

require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/models/Event.php';
require_once __DIR__ . '/includes/layout.php';

checkAuth();

if (($_SESSION['role'] ?? 'attendee') === 'attendee') {
    $_SESSION['flash'] = ['type' => 'error', 'message' => 'You do not have permission to create events.'];
    header('Location: events.php');
    exit;
}

$pageTitle = 'Create Event';
$currentPage = 'events';

$errors = [];
$form = [
    'event_type' => 'in-person',
    'title' => '',
    'slug' => '',
    'category' => '',
    'description' => '',
    'start_datetime' => '',
    'end_datetime' => '',
    'venue' => '',
    'virtual_link' => '',
    'capacity' => 1,
    'ticket_price' => '0.00',
    'currency' => 'USD',
    'visibility' => 'public',
    'registration_close' => '',
    'status' => 'draft',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Invalid CSRF token. Please reload the page.';
    }

    $form = array_merge($form, array_intersect_key($_POST, $form));
    $form['capacity'] = (int) ($_POST['capacity'] ?? 0);
    $form['ticket_price'] = (float) ($_POST['ticket_price'] ?? 0);

    if (trim($form['title']) === '') {
        $errors[] = 'Title is required.';
    } elseif (strlen($form['title']) > 255) {
        $errors[] = 'Title must be 255 characters or less.';
    }

    if (trim($form['category']) === '') {
        $errors[] = 'Category is required.';
    }

    if (trim($form['venue']) === '') {
        $errors[] = 'Venue is required.';
    }

    if (trim($form['start_datetime']) === '') {
        $errors[] = 'Start date and time is required.';
    } elseif (strtotime($form['start_datetime']) === false || strtotime($form['start_datetime']) <= time()) {
        $errors[] = 'Start datetime must be in the future.';
    }

    if (trim($form['end_datetime']) === '') {
        $errors[] = 'End date and time is required.';
    } elseif (strtotime($form['end_datetime']) === false || strtotime($form['end_datetime']) <= strtotime($form['start_datetime'])) {
        $errors[] = 'End datetime must be after start datetime.';
    }

    if ($form['capacity'] < 1) {
        $errors[] = 'Capacity must be at least 1.';
    }

    if ($form['ticket_price'] < 0) {
        $errors[] = 'Ticket price must be 0 or higher.';
    }

    $allowedVisibility = ['public', 'registered', 'invite'];
    if (!in_array($form['visibility'], $allowedVisibility, true)) {
        $form['visibility'] = 'public';
    }

    $allowedEventTypes = ['in-person', 'virtual', 'hybrid'];
    if (!in_array($form['event_type'], $allowedEventTypes, true)) {
        $form['event_type'] = 'in-person';
    }

    $role = $_SESSION['role'] ?? 'attendee';
    if ($role === 'admin') {
        $allowedStatuses = ['draft', 'published', 'cancelled', 'completed'];
    } else {
        $allowedStatuses = ['draft', 'published'];
    }

    if (!in_array($form['status'], $allowedStatuses, true)) {
        $form['status'] = 'draft';
    }

    $coverImagePath = null;
    if (!empty($_FILES['cover_image']['name'] ?? '')) {
        $file = $_FILES['cover_image'];
        if ($file['error'] !== UPLOAD_ERR_OK) {
            $errors[] = 'Error uploading cover image.';
        } else {
            if ($file['size'] > 2 * 1024 * 1024) {
                $errors[] = 'Cover image must be 2MB or less.';
            } else {
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $file['tmp_name']);
                finfo_close($finfo);
                if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
                    $errors[] = 'Cover image must be JPEG or PNG.';
                } else {
                    $ext = $mime === 'image/png' ? '.png' : '.jpg';
                    $name = generateUUID() . $ext;
                    $destDir = __DIR__ . '/uploads/events';
                    if (!is_dir($destDir)) {
                        mkdir($destDir, 0755, true);
                    }
                    $dest = $destDir . '/' . $name;
                    if (!move_uploaded_file($file['tmp_name'], $dest)) {
                        $errors[] = 'Failed to save cover image.';
                    } else {
                        $coverImagePath = 'uploads/events/' . $name;
                    }
                }
            }
        }
    }

    if (empty($errors)) {
        $slug = trim($form['slug']);
        if ($slug === '') {
            $slug = slugify($form['title']);
        }
        $slug = Event::generateUniqueSlug($slug);

        $data = [
            'organizer_id' => $_SESSION['user_id'],
            'title' => trim($form['title']),
            'slug' => $slug,
            'description' => trim($form['description']),
            'category' => trim($form['category']),
            'venue' => trim($form['venue']),
            'start_datetime' => $form['start_datetime'],
            'end_datetime' => $form['end_datetime'],
            'capacity' => $form['capacity'],
            'ticket_price' => $form['ticket_price'],
            'cover_image' => $coverImagePath,
            'status' => $form['status'],
            'is_public' => $form['visibility'] === 'public' ? 1 : 0,
        ];

        try {
            $id = Event::create($data);
            if ($id > 0) {
                $_SESSION['flash'] = ['type' => 'success', 'message' => 'Event created successfully.'];
                header('Location: events.php');
                exit;
            }
        } catch (Exception $e) {
            $errors[] = 'Database Error: ' . $e->getMessage();
        }

        $errors[] = 'Unable to create event. Please try again.';
    }
}

renderHeader($pageTitle, $currentPage);
?>

<div style="max-width: 900px; margin: 0 auto; padding-bottom: 40px;">
    <div style="margin-bottom: 24px;">
        <h1 style="font-size: 2rem; margin-bottom: 8px;">Create New Event</h1>
        <p style="color: #6b7280; font-size: 1.05rem;">Fill out the details below to launch your event on EventFlow Pro.</p>
    </div>

    <?php if ($errors): ?>
        <div class="alert-error" style="margin-bottom: 24px;">
            <ul style="margin-left: 20px;">
                <?php foreach ($errors as $err): ?>
                    <li><?php echo htmlspecialchars($err, ENT_QUOTES, 'UTF-8'); ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <form action="event_create.php" method="post" enctype="multipart/form-data" style="display: flex; flex-direction: column; gap: 24px;">
        <?php echo csrfField(); ?>

        <!-- Basic Information -->
        <div class="card">
            <h2 style="font-size: 1.3rem; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; padding-bottom: 10px;">Basic Information</h2>

            <div class="form-group">
                <label class="form-label" for="title">Event Title <span style="color:#dc2626;">*</span></label>
                <input class="form-input" type="text" name="title" id="title" placeholder="e.g. Annual Tech Conference 2026" value="<?php echo htmlspecialchars($form['title'], ENT_QUOTES, 'UTF-8'); ?>">
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="slug">URL Slug</label>
                    <input class="form-input" type="text" name="slug" id="slug" value="<?php echo htmlspecialchars($form['slug'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Auto-generated if left blank">
                    <div style="font-size: 0.8rem; color: #6b7280; margin-top: 4px;">The vanity link for your event.</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="category">Category <span style="color:#dc2626;">*</span></label>
                    <input class="form-input" type="text" name="category" id="category" placeholder="e.g. Workshop, Networking" value="<?php echo htmlspecialchars($form['category'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>

            <div class="form-group mt-3" style="margin-top: 14px;">
                <label class="form-label" for="description">Detailed Description</label>
                <textarea class="form-textarea" name="description" id="description" rows="5" placeholder="Describe what attendees can expect..."><?php echo htmlspecialchars($form['description'], ENT_QUOTES, 'UTF-8'); ?></textarea>
            </div>
        </div>

        <!-- Scheduling & Location -->
        <div class="card">
            <h2 style="font-size: 1.3rem; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; padding-bottom: 10px;">Scheduling & Location</h2>

            <div class="form-group" style="margin-bottom: 16px;">
                <label class="form-label">Event Format</label>
                <div style="display: flex; gap: 20px; align-items: center; margin-top: 6px;">
                    <?php foreach (['in-person' => 'In-person', 'virtual' => 'Virtual', 'hybrid' => 'Hybrid'] as $key => $label): ?>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;">
                            <input type="radio" name="event_type" value="<?php echo $key; ?>" <?php echo $form['event_type'] === $key ? 'checked' : ''; ?>>
                            <span style="font-weight: 500;"><?php echo $label; ?></span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="start_datetime">Start Date & Time <span style="color:#dc2626;">*</span></label>
                    <input class="form-input" type="datetime-local" name="start_datetime" id="start_datetime" value="<?php echo htmlspecialchars($form['start_datetime'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="end_datetime">End Date & Time <span style="color:#dc2626;">*</span></label>
                    <input class="form-input" type="datetime-local" name="end_datetime" id="end_datetime" value="<?php echo htmlspecialchars($form['end_datetime'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; margin-top: 14px;">
                <div class="form-group">
                    <label class="form-label" for="venue">Physical Venue <span style="color:#dc2626;">*</span></label>
                    <input class="form-input" type="text" name="venue" id="venue" placeholder="e.g. Grand Convention Center" value="<?php echo htmlspecialchars($form['venue'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="virtual_link">Meeting Link (If virtual)</label>
                    <input class="form-input" type="url" name="virtual_link" id="virtual_link" placeholder="https://zoom.us/j/12345678" value="<?php echo htmlspecialchars($form['virtual_link'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
            </div>
        </div>

        <!-- Ticketing & Capacity -->
        <div class="card">
            <h2 style="font-size: 1.3rem; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; padding-bottom: 10px;">Ticketing & Capacity</h2>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px;">
                <div class="form-group">
                    <label class="form-label" for="capacity">Maximum Attendees <span style="color:#dc2626;">*</span></label>
                    <input class="form-input" type="number" name="capacity" id="capacity" min="1" value="<?php echo htmlspecialchars($form['capacity'], ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="form-group">
                    <label class="form-label" for="ticket_price">Ticket Price</label>
                    <input class="form-input" type="number" step="0.01" min="0" name="ticket_price" id="ticket_price" value="<?php echo htmlspecialchars($form['ticket_price'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="0.00 for FREE">
                </div>
                <div class="form-group">
                    <label class="form-label" for="currency">Currency</label>
                    <select class="form-select" name="currency" id="currency">
                        <option value="USD" <?php echo $form['currency'] === 'USD' ? 'selected' : ''; ?>>USD ($)</option>
                        <option value="EUR" <?php echo $form['currency'] === 'EUR' ? 'selected' : ''; ?>>EUR (€)</option>
                        <option value="GBP" <?php echo $form['currency'] === 'GBP' ? 'selected' : ''; ?>>GBP (£)</option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Media Upload -->
        <div class="card">
            <h2 style="font-size: 1.3rem; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; padding-bottom: 10px;">Promotional Media</h2>

            <div class="form-group">
                <label class="form-label" style="margin-bottom: 8px;">Cover Image</label>
                <div class="upload-zone" id="uploadDropzone" onclick="document.getElementById('cover_image').click()" style="transition: background 0.2s;">
                    <div style="font-size: 2.5rem; margin-bottom: 10px;">📷</div>
                    <div style="font-weight: 600; font-size: 1.1rem; color: #1B2E4B;">Click to upload or drag and drop</div>
                    <div style="font-size: 0.85rem; color: #6b7280; margin-top: 6px;">SVG, PNG, JPG or GIF (max. 2MB)</div>
                </div>
                <input type="file" name="cover_image" id="cover_image" accept="image/jpeg,image/png" style="display:none;">
                <div id="preview" style="margin-top:16px; text-align:center;"></div>
            </div>
        </div>

        <!-- Access & Status -->
        <div class="card">
            <h2 style="font-size: 1.3rem; margin-bottom: 16px; border-bottom: 1px solid #e5e7eb; padding-bottom: 10px;">Privacy & Publishing</h2>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; margin-bottom: 16px;">
                <div class="form-group">
                    <label class="form-label" for="visibility">Event Visibility</label>
                    <select class="form-select" name="visibility" id="visibility">
                        <option value="public" <?php echo $form['visibility'] === 'public' ? 'selected' : ''; ?>>🌍 Public (Visible to everyone)</option>
                        <option value="registered" <?php echo $form['visibility'] === 'registered' ? 'selected' : ''; ?>>🔒 Registered Users Only</option>
                        <option value="invite" <?php echo $form['visibility'] === 'invite' ? 'selected' : ''; ?>>✉️ Invite Only</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="registration_close">Registration Deadline</label>
                    <input class="form-input" type="date" name="registration_close" id="registration_close" value="<?php echo htmlspecialchars($form['registration_close'], ENT_QUOTES, 'UTF-8'); ?>">
                    <div style="font-size: 0.8rem; color: #6b7280; margin-top: 4px;">Optional cutoff date for ticket sales.</div>
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Publishing Status</label>
                <div style="display: flex; gap: 20px; align-items: center; margin-top: 6px; padding: 12px; background: #f9fafb; border-radius: 8px; border: 1px solid #e5e7eb;">
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="radio" name="status" value="draft" <?php echo $form['status'] === 'draft' ? 'checked' : ''; ?>> <span class="badge badge-draft">Draft</span></label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="radio" name="status" value="published" <?php echo $form['status'] === 'published' ? 'checked' : ''; ?>> <span class="badge badge-published">Published</span></label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="radio" name="status" value="cancelled" <?php echo $form['status'] === 'cancelled' ? 'checked' : ''; ?>> <span class="badge badge-cancelled">Cancelled</span></label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="radio" name="status" value="completed" <?php echo $form['status'] === 'completed' ? 'checked' : ''; ?>> <span class="badge badge-completed">Completed</span></label>
                    <?php else: ?>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="radio" name="status" value="draft" <?php echo $form['status'] === 'draft' ? 'checked' : ''; ?>> <span class="badge badge-draft">Draft</span></label>
                        <label style="display:flex; align-items:center; gap:6px; cursor:pointer;"><input type="radio" name="status" value="published" <?php echo $form['status'] === 'published' ? 'checked' : ''; ?>> <span class="badge badge-published">Published</span></label>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 10px;">
            <a href="events.php" class="btn" style="background:#e5e7eb; color:#374151;">Cancel</a>
            <button type="submit" class="btn btn-primary" style="padding: 12px 30px; font-size: 1.1rem; box-shadow: 0 4px 14px rgba(37,99,235,0.3);">Launch Event</button>
        </div>
    </form>
</div>

<script>
    const titleInput = document.getElementById('title');
    const slugInput = document.getElementById('slug');
    const coverInput = document.getElementById('cover_image');
    const preview = document.getElementById('preview');
    const dropzone = document.getElementById('uploadDropzone');

    const slugify = text => text.toString().toLowerCase().trim().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');

    titleInput.addEventListener('input', () => {
        if (!slugInput.value || slugInput.value === slugify(titleInput.value.slice(0, -1))) {
            slugInput.value = slugify(titleInput.value);
        }
    });

    coverInput.addEventListener('change', () => {
        const file = coverInput.files[0];
        if (!file) {
            preview.innerHTML = '';
            dropzone.style.display = 'block';
            return;
        }
        const reader = new FileReader();
        reader.onload = e => {
            dropzone.style.display = 'none';
            preview.innerHTML = `
                <div style="position:relative; display:inline-block; border-radius: 12px; overflow:hidden; box-shadow: 0 4px 15px rgba(0,0,0,0.1);">
                    <img src="${e.target.result}" style="max-height: 250px; display: block;"/>
                    <button type="button" onclick="document.getElementById('cover_image').value=''; document.getElementById('cover_image').dispatchEvent(new Event('change'));" style="position:absolute; top:10px; right:10px; background:#dc2626; color:white; border:none; border-radius:50%; width:30px; height:30px; cursor:pointer; font-weight:bold;">×</button>
                </div>
            `;
        };
        reader.readAsDataURL(file);
    });
</script>

<?php renderFooter(); ?>