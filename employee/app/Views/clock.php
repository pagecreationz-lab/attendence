<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Employee clock · Revampfy</title>
<link rel="stylesheet" href="<?= esc(base_url('revampfy.css'), 'attr') ?>">
</head>
<?php $notice = session()->getFlashdata('notice'); ?>
<?php if (!$employee): ?>
<body class="auth">
<main class="auth-card">
    <div class="brand"><span class="logo">R</span><span>Revampfy<small>ATTENDANCE</small></span></div>
    <h1>Employee sign in</h1>
    <p class="muted">View your shift and administrator-recorded attendance.</p>
    <?php if ($notice): ?><p class="notice error" role="alert"><?= esc($notice) ?></p><?php endif ?>
    <form method="post" action="<?= esc(site_url('login'), 'attr') ?>" class="form-stack">
        <?= csrf_field() ?>
        <label>Employee code<input name="code" maxlength="24" required autocomplete="username"></label>
        <label>Password<input type="password" name="password" maxlength="72" required autocomplete="current-password"></label>
        <button class="button primary">Sign in</button>
    </form>
</main>
<?php else: ?>
<body>
<main class="content clock-content">
    <header class="clock-top">
        <div class="brand"><span class="logo">R</span><span>Revampfy<small>ATTENDANCE</small></span></div>
        <form method="post" action="<?= esc(site_url('logout'), 'attr') ?>"><?= csrf_field() ?><button class="button secondary">Sign out</button></form>
    </header>
    <div class="page-heading"><div><p class="eyebrow"><?= esc($now->format('l, F j, Y')) ?></p><h1>My attendance</h1><p class="muted"><?= esc($employee['name']) ?> · <?= esc($employee['department']) ?></p></div><span class="timezone">IST · Asia/Kolkata</span></div>
    <?php if ($notice): ?><p class="notice" role="status"><?= esc($notice) ?></p><?php endif ?>
    <?php $today = ($history[0]['work_date'] ?? null) === $now->format('Y-m-d') ? $history[0] : null; ?>
    <section class="card clock-card">
        <h2>Today’s attendance</h2>
        <p class="shift-summary"><?= esc($employee['shift_name'] ?? 'No shift assigned') ?><?php if (!empty($employee['shift_starts_at'])): ?> · <?= esc(substr($employee['shift_starts_at'], 0, 5)) ?>–<?= esc(substr($employee['shift_ends_at'], 0, 5)) ?><?php endif ?></p>
        <?php if ($now->format('Y-m-d') < $employee['joined_on']): ?>
            <p class="muted">Clock access starts on <?= esc($employee['joined_on']) ?>.</p>
        <?php elseif (!$today): ?>
            <p class="muted">Not marked yet. Your administrator records punches, breaks, permissions and leave.</p>
        <?php else: ?>
            <p class="attendance-line"><span class="pill <?= esc(str_replace(' ', '-', strtolower($today['status'])), 'attr') ?>"><?= esc($today['status']) ?></span></p>
            <div class="timeline-grid"><span><small>Punch-in</small><?= esc($today['checked_in'] ? substr($today['checked_in'], 0, 5) : '—') ?></span><span><small>Break</small><?= esc($today['break_started'] ? substr($today['break_started'], 0, 5).'–'.substr($today['break_ended'], 0, 5) : '—') ?></span><span><small>Permission</small><?= esc($today['permission_started'] ? substr($today['permission_started'], 0, 5).'–'.substr($today['permission_ended'], 0, 5) : '—') ?></span><span><small>Punch-out</small><?= esc($today['checked_out'] ? substr($today['checked_out'], 0, 5) : '—') ?></span></div>
        <?php endif ?>
    </section>
    <section class="card">
        <div class="section-heading"><h2>Recent attendance</h2></div>
        <div class="table-wrap"><table><thead><tr><th>Date</th><th>Status</th><th>Punch-in</th><th>Break</th><th>Permission</th><th>Punch-out</th></tr></thead><tbody>
        <?php foreach ($history as $row): ?>
        <tr><td><?= esc($row['work_date']) ?></td><td><span class="pill <?= esc(str_replace(' ', '-', strtolower($row['status'])), 'attr') ?>"><?= esc($row['status']) ?></span></td><td><?= esc($row['checked_in'] ? substr($row['checked_in'], 0, 5) : '—') ?></td><td><?= esc($row['break_started'] ? substr($row['break_started'], 0, 5).'–'.substr($row['break_ended'], 0, 5) : '—') ?></td><td><?= esc($row['permission_started'] ? substr($row['permission_started'], 0, 5).'–'.substr($row['permission_ended'], 0, 5) : '—') ?></td><td><?= esc($row['checked_out'] ? substr($row['checked_out'], 0, 5) : '—') ?></td></tr>
        <?php endforeach ?>
        <?php if (!$history): ?><tr><td class="empty" colspan="6">Your attendance will appear here.</td></tr><?php endif ?>
        </tbody></table></div>
    </section>
</main>
<?php endif ?>
</body>
</html>
