<?php

function renderHeader(string $pageTitle, string $currentPage, string $topbarActions = ''): void {
    $mode = $_SESSION['mode'] ?? 'Production';
    $userName = $_SESSION['name'] ?? 'Guest';
    $userRole = $_SESSION['role'] ?? 'attendee';

    $links = [
        'events' => ['label' => 'Events', 'href' => 'events.php'],
        'create' => ['label' => 'Create Event', 'href' => 'event_create.php'],
        'attendees' => ['label' => 'Attendees', 'href' => 'attendees.php'],
        'reports' => ['label' => 'Reports', 'href' => 'reports.php'],
        'profile' => ['label' => 'Profile', 'href' => 'profile.php'],
    ];

    if ($userRole === 'admin') {
        $links['users'] = ['label' => 'Users', 'href' => 'admin_users.php'];
    }

    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?> - EventFlow Pro</title>
        <link rel="stylesheet" href="assets/css/style.css">
    </head>
    <body>
        <div class="layout">
            <aside class="sidebar">
                <div class="logo">EventFlow Pro</div>
                <div class="badge badge-published" style="margin:0 auto;"><?php echo htmlspecialchars($mode, ENT_QUOTES, 'UTF-8'); ?></div>
                <nav>
                    <?php foreach ($links as $key => $item): ?>
                        <a href="<?php echo $item['href']; ?>" class="<?php echo $currentPage === $key ? 'active' : ''; ?>"><?php echo htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8'); ?></a>
                    <?php endforeach; ?>
                </nav>

                <div style="margin-top:auto; padding-top: 18px; border-top: 1px solid rgba(255,255,255,.15);">
                    <div><strong><?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?></strong></div>
                    <div class="badge badge-published" style="background:#2563EB;margin-top:6px;"><?php echo htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8'); ?></div>
                    <div style="margin-top: 10px;"><a href="../logout.php" style="color:#f8fafc;">Logout</a></div>
                </div>
            </aside>

            <div style="flex:1;">
                <div class="topbar">
                    <div class="title"><?php echo htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8'); ?></div>
                    <div class="actions"><?php echo $topbarActions; ?></div>
                </div>
                <main class="content">
                    <?php if (!empty($_SESSION['flash'])):
                        $flash = $_SESSION['flash'];
                        unset($_SESSION['flash']);
                    ?>
                        <div class="<?php echo ($flash['type'] ?? 'success') === 'error' ? 'alert-error' : 'alert-success'; ?>">
                            <?php echo htmlspecialchars($flash['message'] ?? '', ENT_QUOTES, 'UTF-8'); ?>
                        </div>
                    <?php endif; ?>
<?php
}

function renderFooter(): void {
    ?>
                </main>
            </div>
        </div>
        <script src="assets/js/main.js"></script>
    </body>
    </html>
<?php
}
