<?php

require_once __DIR__ . '/includes/layout.php';
require_once __DIR__ . '/includes/db.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/csrf.php';
require_once __DIR__ . '/models/Event.php';
require_once __DIR__ . '/models/Registration.php';

checkAuth();

$userId = $_SESSION['user_id'] ?? 0;
$userRole = $_SESSION['role'] ?? 'attendee';

// POST handler for attendee registration
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'register') {
    if (!validateCSRFToken($_POST['csrf_token'] ?? '')) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid CSRF token.'];
        header('Location: events.php');
        exit;
    }

    $eventId = isset($_POST['event_id']) ? (int) $_POST['event_id'] : 0;
    if ($eventId <= 0 || $userId <= 0) {
        $_SESSION['flash'] = ['type' => 'danger', 'message' => 'Invalid event or user information.'];
    } else {
        $result = Registration::register($eventId, $userId);
        $_SESSION['flash'] = ['type' => $result['success'] ? 'success' : 'danger', 'message' => $result['message']];
    }

    header('Location: events.php');
    exit;
}

// Preload attendee registrations to avoid repeated queries in the loop
$registeredEventIds = [];
if ($userRole === 'attendee' && $userId > 0) {
    $regs = Registration::getByUser($userId);
    foreach ($regs as $r) {
        $registeredEventIds[(int) $r['event_id']] = true;
    }
}

$pageTitle = 'Events';
$currentPage = 'events';

$filters = [
    'category' => trim($_GET['category'] ?? ''),
    'status' => trim($_GET['status'] ?? ''),
    'search' => trim($_GET['search'] ?? ''),
    'date_from' => trim($_GET['date_from'] ?? ''),
    'date_to' => trim($_GET['date_to'] ?? ''),
];

$page = isset($_GET['page']) ? max(1, (int) $_GET['page']) : 1;
$perPage = 12;

$events = Event::getAll($filters, $page, $perPage);
$totalCount = Event::countAll($filters);
$categories = Event::getCategories();

$userRole = $_SESSION['role'] ?? 'attendee';
$topbarActions = '';
if (in_array($userRole, ['admin', 'organizer'])) {
    $topbarActions = '<a href="event_create.php" class="btn btn-primary">Create Event</a>';
}

renderHeader($pageTitle, $currentPage, $topbarActions);

function buildQuery(array $filters, int $page): string {
    $params = [];
    if ($filters['category'] !== '') { $params['category'] = $filters['category']; }
    if ($filters['status'] !== '') { $params['status'] = $filters['status']; }
    if ($filters['search'] !== '') { $params['search'] = $filters['search']; }
    if ($filters['date_from'] !== '') { $params['date_from'] = $filters['date_from']; }
    if ($filters['date_to'] !== '') { $params['date_to'] = $filters['date_to']; }
    $params['page'] = $page;
    return '?' . http_build_query($params);
}

function statusBadgeClass(string $status): string {
    return match (strtolower($status)) {
        'draft' => 'badge-draft',
        'published' => 'badge-published',
        'cancelled' => 'badge-cancelled',
        'completed' => 'badge-completed',
        default => 'badge-draft',
    };
}

?>

<div class="card" style="margin-bottom: 14px;"> 
    <div style="display:flex; justify-content:space-between; align-items:center; gap:10px;">
        <span style="font-weight:700;">Platform Mode:</span>
        <span class="badge badge-published"><?= htmlspecialchars(strtoupper($_SESSION['mode'] ?? 'PRODUCTION')); ?></span>
    </div>
    <p style="margin-top:8px; color:#4b5563;">Browse and manage events across your organization. Use filters to refine results.</p>
</div>

<div class="card" style="margin-bottom:16px;">
    <form method="GET" action="events.php" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(180px, 1fr)); gap:10px; align-items:end;">
        <div class="form-group"><label class="form-label" for="category">Category</label>
            <select class="form-select" name="category" id="category">
                <option value="">All Categories</option>
                <?php foreach ($categories as $category): ?>
                    <option value="<?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?>" <?php if ($filters['category'] === $category['name']) echo 'selected'; ?>>
                        <?php echo htmlspecialchars($category['name'], ENT_QUOTES, 'UTF-8'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="form-group"><label class="form-label" for="status">Status</label>
            <select class="form-select" name="status" id="status">
                <option value="">All Statuses</option>
                <option value="draft" <?php if ($filters['status'] === 'draft') echo 'selected'; ?>>Draft</option>
                <option value="published" <?php if ($filters['status'] === 'published') echo 'selected'; ?>>Published</option>
                <option value="cancelled" <?php if ($filters['status'] === 'cancelled') echo 'selected'; ?>>Cancelled</option>
                <option value="completed" <?php if ($filters['status'] === 'completed') echo 'selected'; ?>>Completed</option>
            </select>
        </div>
        <div class="form-group"><label class="form-label" for="date_from">Date From</label>
            <input class="form-input" type="date" name="date_from" id="date_from" value="<?php echo htmlspecialchars($filters['date_from'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group"><label class="form-label" for="date_to">Date To</label>
            <input class="form-input" type="date" name="date_to" id="date_to" value="<?php echo htmlspecialchars($filters['date_to'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div class="form-group"><label class="form-label" for="search">Search</label>
            <input class="form-input" type="text" name="search" id="search" placeholder="Search event titles" value="<?php echo htmlspecialchars($filters['search'], ENT_QUOTES, 'UTF-8'); ?>">
        </div>
        <div style="align-self:center; display:flex; gap:8px;">
            <button class="btn btn-primary" type="submit">Filter</button>
            <button class="btn" type="button" id="toggleViewBtn">Grid View</button>
        </div>
    </form>
</div>

<?php if (empty($events)): ?>
    <div class="card">No events found matching your criteria.</div>
<?php else: ?>
    <div id="gridView" class="event-grid">
        <?php foreach ($events as $event): ?>
            <?php
            $registered = (int) ($event['registered_count'] ?? 0);
            $capacity = (int) ($event['capacity'] ?? 0);
            $percent = $capacity > 0 ? min(100, (int) round(($registered / $capacity) * 100)) : 0;
            $price = floatval($event['ticket_price'] ?? 0);
            ?>
            <div class="event-card">
                <div style="height:150px; border-radius:8px; overflow:hidden; background:#f3f4f6; display:flex; align-items:center; justify-content:center;">
                    <?php if (!empty($event['cover_image'])): ?>
                        <img src="<?php echo htmlspecialchars($event['cover_image'], ENT_QUOTES, 'UTF-8'); ?>" alt="Cover" style="width:100%;height:100%;object-fit:cover;" />
                    <?php else: ?>
                        <span style="font-size:2rem;">🎟️</span>
                    <?php endif; ?>
                </div>
                <div style="margin-top: 10px; display:flex; justify-content:space-between; align-items:center;">
                    <span class="badge <?php echo statusBadgeClass($event['status']); ?>"><?php echo htmlspecialchars(ucfirst($event['status']), ENT_QUOTES, 'UTF-8'); ?></span>
                    <span class="badge <?php echo statusBadgeClass($event['status']); ?>"><?php echo htmlspecialchars($event['category_name'] ?? $event['category'] ?? '', ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <h3 style="font-size:1.1rem; margin:10px 0;"><?php echo htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'); ?></h3>
                <p style="font-size:.9rem; color:#4b5563; margin-bottom:4px;"><strong>Date:</strong> <?php echo htmlspecialchars(date('d M Y H:i', strtotime($event['start_datetime'] ?? '')), ENT_QUOTES, 'UTF-8'); ?> - <?php echo htmlspecialchars(date('H:i', strtotime($event['end_datetime'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></p>
                <p style="font-size:.9rem; color:#4b5563; margin-bottom:4px;"><strong>Venue:</strong> <?php echo htmlspecialchars($event['venue'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></p>
                <div class="capacity-bar"><div class="fill" style="width: <?php echo $percent; ?>%;"></div></div>
                <p style="font-size:.8rem; color:#6b7280; margin-top:4px;"><?php echo $registered; ?> / <?php echo $capacity > 0 ? $capacity : 'Unlimited'; ?> registered</p>
                <div style="margin-top:10px; display:flex; justify-content:space-between; align-items:center;">
                    <div class="badge <?php echo $price <= 0 ? 'badge-published' : 'badge-completed'; ?>"><?php echo $price <= 0 ? 'FREE' : '$' . number_format($price, 2); ?></div>
                    <?php if ($userRole === 'attendee'): ?>
                        <?php if (!empty($registeredEventIds[(int)$event['id']])): ?>
                            <button class="btn" style="background:#9ca3af; color:white; cursor:not-allowed;" disabled>Registered ✓</button>
                        <?php else: ?>
                            <form method="POST" action="events.php" style="display:inline; margin:0; padding:0;">
                                <?php echo csrfField(); ?>
                                <input type="hidden" name="action" value="register">
                                <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">
                                <button type="submit" class="btn btn-primary">Register</button>
                            </form>
                        <?php endif; ?>
                    <?php else: ?>
                        <a class="btn btn-primary" href="event_edit.php?id=<?php echo (int)$event['id']; ?>">Edit</a>
                    <?php endif; ?>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div id="listView" style="display:none;" class="table-wrap">
        <table>
            <thead>
                <tr>
                    <th>Title</th><th>Category</th><th>Date</th><th>Venue</th><th>Capacity</th><th>Status</th><th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($events as $event): ?>
                    <?php
                    $registered = (int) ($event['registered_count'] ?? 0);
                    $capacity = (int) ($event['capacity'] ?? 0);
                    $price = floatval($event['ticket_price'] ?? 0);
                    ?>
                    <tr>
                        <td><?php echo htmlspecialchars($event['title'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($event['category_name'] ?? $event['category'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars(date('d M Y', strtotime($event['start_datetime'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($event['venue'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo $registered; ?> / <?php echo $capacity > 0 ? $capacity : 'Unlimited'; ?></td>
                        <td><span class="badge <?php echo statusBadgeClass($event['status']); ?>"><?php echo htmlspecialchars(ucfirst($event['status']), ENT_QUOTES, 'UTF-8'); ?></span></td>
                        <td>
                            <?php if ($userRole === 'attendee'): ?>
                                <?php if (!empty($registeredEventIds[(int)$event['id']])): ?>
                                    <button class="btn" style="background:#9ca3af; color:white; cursor:not-allowed;" disabled>Registered ✓</button>
                                <?php else: ?>
                                    <form method="POST" action="events.php" style="display:inline; margin:0; padding:0;">
                                        <?php echo csrfField(); ?>
                                        <input type="hidden" name="action" value="register">
                                        <input type="hidden" name="event_id" value="<?php echo (int)$event['id']; ?>">
                                        <button type="submit" class="btn btn-primary">Register</button>
                                    </form>
                                <?php endif; ?>
                            <?php else: ?>
                                <a class="btn btn-primary" href="event_edit.php?id=<?php echo (int)$event['id']; ?>">Edit</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div style="margin-top: 16px; display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
        <?php
        $totalPages = max(1, (int) ceil($totalCount / $perPage));
        for ($i = 1; $i <= $totalPages; $i++):
            $query = buildQuery($filters, $i);
        ?>
            <a class="btn" href="events.php<?php echo $query; ?>" style="background: <?php echo $i === $page ? '#2563EB' : '#fff'; ?>; color: <?php echo $i === $page ? '#fff' : '#1B2E4B'; ?>; border: 1px solid #d1d5db;"><?php echo $i; ?></a>
        <?php endfor; ?>
    </div>
<?php endif; ?>

<script>
    const toggleBtn = document.getElementById('toggleViewBtn');
    const gridView = document.getElementById('gridView');
    const listView = document.getElementById('listView');

    function setView(mode) {
        if (mode === 'list') {
            gridView.style.display = 'none';
            listView.style.display = 'block';
            toggleBtn.textContent = 'List View';
        } else {
            gridView.style.display = 'grid';
            listView.style.display = 'none';
            toggleBtn.textContent = 'Grid View';
        }
        localStorage.setItem('eventsView', mode);
    }

    const stored = localStorage.getItem('eventsView') || 'grid';
    setView(stored);

    toggleBtn.addEventListener('click', () => {
        setView(gridView.style.display === 'none' ? 'grid' : 'list');
    });
</script>

<?php renderFooter(); ?>
