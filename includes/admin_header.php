<?php
// includes/admin_header.php
// Usage: include at top of each admin page
// Requires $page_title and $active_nav to be set before including
requireAdminLogin();

// Total unread driver messages across ALL threads, for the sidebar badge.
$unreadMessagesCount = 0;
if (isset($conn)) {
    $unreadResult = $conn->query("SELECT COUNT(*) AS cnt FROM driver_message WHERE sender='driver' AND is_read=0");
    if ($unreadResult) {
        $unreadMessagesCount = (int) ($unreadResult->fetch_assoc()['cnt'] ?? 0);
    }
}

// Pending driver registrations awaiting approval, for the sidebar badge.
$pendingDriverCount = 0;
if (isset($conn)) {
    $pendingDriverResult = $conn->query("SELECT COUNT(*) AS cnt FROM driver WHERE is_verified=0");
    if ($pendingDriverResult) {
        $pendingDriverCount = (int) ($pendingDriverResult->fetch_assoc()['cnt'] ?? 0);
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>BiMAP Admin — <?= htmlspecialchars($page_title ?? 'Dashboard') ?></title>
<link rel="icon" type="image/png" href="/assets/Malita_logo.png">
<link href="https://fonts.googleapis.com/css2?family=Nunito:wght@400;600;700;800;900&display=swap" rel="stylesheet">
<style>
  *, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
  html { -webkit-text-size-adjust: 100%; }
  body { font-family: 'Nunito', sans-serif; background: #f0f4f8; color: #1a1a2e; display: flex; flex-direction: column; min-height: 100vh; }
  img, video { max-width: 100%; }

  /* TOP BAR */
  .topbar {
    background: #1a1a2e;
    color: white;
    height: 30px;
    padding: 0 24px;
    display: flex;
    align-items: center;
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.5px;
    position: sticky;
    top: 0;
    z-index: 50;
  }

  /* MAIN LAYOUT */
  .layout { display: flex; flex: 1; }

  /* SIDEBAR */
  .sidebar {
    width: 170px;
    background: linear-gradient(180deg, #1a73e8 0%, #0d47a1 100%);
    display: flex;
    flex-direction: column;
    position: sticky;
    top: 30px;
    height: calc(100vh - 30px);
    flex-shrink: 0;
    overflow: hidden;
  }
  .sidebar-logo {
    padding: 12px 16px 10px;
    border-bottom: 1px solid rgba(255,255,255,0.15);
    display: flex;
    align-items: center;
    gap: 10px;
    flex-shrink: 0;
  }
  .sidebar-logo .logo-icon {
    width: 42px; height: 42px;
    background: white;
    border-radius: 10px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
  }
  .sidebar-logo .brand-text {
    font-size: 22px;
    font-weight: 900;
    color: white;
    letter-spacing: -0.5px;
  }
  .sidebar-nav {
    flex: 1;
    min-height: 0;
    overflow-y: auto;
    scrollbar-width: none;
    padding: 6px 0;
  }
  .sidebar-nav::-webkit-scrollbar { display: none; }
  .nav-item {
    display: flex; align-items: center; gap: 10px;
    padding: 9px 16px;
    color: rgba(255,255,255,0.8);
    text-decoration: none;
    font-size: 14px;
    font-weight: 700;
    transition: background 0.15s, color 0.15s;
    border-radius: 0;
    position: relative;
  }
  .nav-item:hover { background: rgba(255,255,255,0.15); color: white; }
  .nav-item.active { background: rgba(255,255,255,0.22); color: white; }
  .nav-item svg { flex-shrink: 0; opacity: 0.9; }
  .nav-badge {
    margin-left: auto;
    background: #e53935;
    color: white;
    font-size: 11px;
    font-weight: 800;
    min-width: 18px;
    height: 18px;
    border-radius: 9px;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 5px;
    line-height: 1;
  }
  .nav-logout {
    flex-shrink: 0;
    border-top: 1px solid rgba(255,255,255,0.15);
    background: rgba(0,0,0,0.12);
  }

  /* Shorter screens: tighten the sidebar */
  @media (max-height: 820px) {
    .sidebar-logo img { width: 80px !important; }
    .nav-item { padding: 7px 16px; font-size: 13px; }
  }

  /* MAIN CONTENT (no overflow:hidden here, see sticky header note) */
  .main-content { flex: 1; display: flex; flex-direction: column; min-width: 0; }

  /* HEADER */
  .page-header {
    background: white;
    border-bottom: 1px solid #e0e7ef;
    padding: 14px 28px;
    display: flex; align-items: center; justify-content: space-between;
    gap: 12px;
    position: sticky;
    top: 30px;
    z-index: 40;
    box-shadow: 0 2px 6px rgba(0,0,0,0.04);
  }
  .header-left { display: flex; align-items: center; gap: 10px; min-width: 0; }
  .page-header h1 {
    font-size: 22px; font-weight: 900; color: #1a1a2e;
    white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
  }
  .menu-toggle {
    display: none;
    background: none; border: none; cursor: pointer;
    width: 40px; height: 40px;
    border-radius: 8px;
    align-items: center; justify-content: center;
    color: #1a1a2e; flex-shrink: 0;
  }
  .menu-toggle:hover { background: #f0f4f8; }
  .admin-info { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
  .admin-info .bell { position: relative; }
  .admin-info .bell svg { cursor: pointer; }
  .admin-name { font-weight: 800; font-size: 15px; }
  .admin-avatar {
    width: 38px; height: 38px;
    background: #e0e7ef;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    overflow: hidden;
    text-decoration: none;
    flex-shrink: 0;
    transition: box-shadow 0.15s, transform 0.1s;
  }
  .admin-avatar:hover { box-shadow: 0 0 0 3px rgba(26,115,232,0.25); transform: translateY(-1px); }
  .admin-avatar img { width: 100%; height: 100%; object-fit: cover; }

  /* SIDEBAR BACKDROP (mobile drawer) */
  .sidebar-backdrop {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,0.45);
    z-index: 55;
  }

  /* PAGE BODY */
  .page-body { padding: 24px 28px; flex: 1; overflow-y: auto; }

  /* DASHBOARD GRID */
  .dashboard-grid {
    display: grid;
    grid-template-columns: 1fr 380px;
    gap: 20px;
    margin-bottom: 20px;
  }
  .dashboard-grid > * { min-width: 0; }

  /* STAT CARDS */
  .stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
    margin-bottom: 24px;
  }
  .stat-card {
    background: white;
    border-radius: 14px;
    padding: 20px 20px;
    display: flex; align-items: center; gap: 16px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    transition: transform 0.15s, box-shadow 0.15s;
  }
  .stat-card:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(0,0,0,0.1); }
  .stat-icon {
    width: 52px; height: 52px;
    background: #f0f4ff;
    border-radius: 12px;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
  }
  .stat-info .num { font-size: 26px; font-weight: 900; color: #1a1a2e; line-height: 1; }
  .stat-info .lbl { font-size: 13px; color: #888; font-weight: 700; margin-top: 2px; }

  /* CARD */
  .card {
    background: white;
    border-radius: 14px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.06);
    overflow: hidden;
  }
  .card-header {
    padding: 18px 22px 14px;
    display: flex; align-items: center; justify-content: space-between;
    border-bottom: 1px solid #f0f4f8;
  }
  .card-header h2 { font-size: 17px; font-weight: 800; }
  /* Tables scroll sideways inside their card instead of breaking the page */
  .card-body { padding: 0; overflow-x: auto; -webkit-overflow-scrolling: touch; }

  /* TABLE */
  table { width: 100%; border-collapse: collapse; }
  thead th {
    padding: 12px 16px;
    text-align: left;
    font-size: 13px;
    font-weight: 800;
    color: #888;
    border-bottom: 1px solid #f0f4f8;
    background: #fafbfd;
  }
  tbody td {
    padding: 13px 16px;
    font-size: 14px;
    border-bottom: 1px solid #f5f7fa;
    vertical-align: middle;
  }
  tbody tr:last-child td { border-bottom: none; }
  tbody tr:hover { background: #fafcff; }

  /* BADGES */
  .badge {
    display: inline-block;
    padding: 5px 14px;
    border-radius: 20px;
    font-size: 12px;
    font-weight: 800;
    letter-spacing: 0.3px;
  }
  .badge-pending { background: #fff3cd; color: #856404; }
  .badge-resolved { background: #d4edda; color: #155724; }
  .badge-yes { background: #d4edda; color: #155724; }
  .badge-no { background: #fde8e8; color: #9b2226; }
  .badge-residents { background: #e3f2fd; color: #1565c0; }
  .badge-drivers { background: #f3e5f5; color: #6a1b9a; }
  .badge-all { background: #e8f5e9; color: #2e7d32; }

  /* BUTTONS */
  .btn {
    display: inline-flex; align-items: center; gap: 6px;
    padding: 8px 16px;
    border-radius: 8px;
    font-size: 13px;
    font-weight: 800;
    font-family: 'Nunito', sans-serif;
    cursor: pointer;
    border: none;
    text-decoration: none;
    transition: opacity 0.15s, transform 0.1s;
  }
  .btn:hover { opacity: 0.88; transform: translateY(-1px); }
  .btn-primary { background: #1a73e8; color: white; }
  .btn-success { background: #28a745; color: white; }
  .btn-danger { background: #dc3545; color: white; }
  .btn-sm { padding: 5px 12px; font-size: 12px; }
  .btn-view { background: #1a73e8; color: white; padding: 6px 14px; font-size: 12px; font-weight: 700; border-radius: 6px; text-decoration: none; display: inline-block; transition: opacity 0.15s; }
  .btn-view:hover { opacity: 0.85; }

  /* ACTIVITY LIST */
  .activity-item {
    display: flex; align-items: flex-start; gap: 12px;
    padding: 12px 18px;
    border-bottom: 1px solid #f5f7fa;
    transition: background 0.1s;
  }
  .activity-item:last-child { border-bottom: none; }
  .activity-item:hover { background: #fafcff; }
  .activity-bell {
    width: 34px; height: 34px;
    background: #f0f4ff;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    flex-shrink: 0;
    margin-top: 2px;
  }
  .activity-text { font-size: 13px; font-weight: 700; line-height: 1.4; word-break: break-word; }
  .activity-time { font-size: 11px; color: #aaa; font-weight: 600; margin-top: 2px; }
  .activity-action { margin-left: auto; flex-shrink: 0; }

  /* MODAL */
  .modal-overlay {
    display: none;
    position: fixed; inset: 0;
    background: rgba(0,0,0,0.45);
    z-index: 1000;
    align-items: center; justify-content: center;
    padding: 12px;
  }
  .modal-overlay.open { display: flex; }
  .modal {
    background: white;
    border-radius: 18px;
    width: 100%;
    max-width: 480px;
    max-height: calc(100vh - 24px);
    max-height: calc(100dvh - 24px);
    display: flex;
    flex-direction: column;
    overflow: hidden;
    box-shadow: 0 25px 60px rgba(0,0,0,0.3);
    animation: modalIn 0.2s ease;
  }
  .modal form { display: flex; flex-direction: column; min-height: 0; flex: 1; }
  @keyframes modalIn { from { transform: scale(0.95); opacity: 0; } to { transform: scale(1); opacity: 1; } }
  .modal-header {
    background: linear-gradient(135deg, #1a73e8, #0d47a1);
    padding: 20px 24px;
    color: white;
    font-size: 18px;
    font-weight: 900;
    flex-shrink: 0;
  }
  .modal-body { padding: 24px; overflow-y: auto; min-height: 0; }
  .modal-footer { padding: 0 24px 24px; display: flex; gap: 10px; justify-content: flex-end; flex-shrink: 0; }
  .form-group { margin-bottom: 18px; }
  .form-group label { display: block; font-weight: 800; font-size: 13px; margin-bottom: 6px; color: #333; }
  .form-group label .req { color: #e53935; margin-left: 2px; }
  .form-control {
    width: 100%;
    padding: 11px 14px;
    border: 2px solid #e0e7ef;
    border-radius: 10px;
    font-size: 14px;
    font-family: 'Nunito', sans-serif;
    outline: none;
    transition: border-color 0.2s;
  }
  .form-control:focus { border-color: #1a73e8; }
  textarea.form-control { min-height: 100px; resize: vertical; }
  .radio-group { display: flex; gap: 20px; margin-top: 8px; flex-wrap: wrap; }
  .radio-label {
    display: flex; align-items: center; gap: 8px;
    font-weight: 700; font-size: 14px; cursor: pointer;
  }
  .radio-label input[type=radio] { accent-color: #1a73e8; width: 18px; height: 18px; }

  /* ALERT */
  .alert { padding: 12px 16px; border-radius: 10px; font-size: 14px; font-weight: 700; margin-bottom: 16px; }
  .alert-success { background: #d4edda; color: #155724; border: 1px solid #c3e6cb; }
  .alert-error { background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb; }

  /* PAGINATION */
  .pagination { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 18px; }
  .page-link {
    padding: 7px 13px; border-radius: 7px; font-size: 13px; font-weight: 700;
    background: white; border: 1px solid #e0e7ef; color: #333; text-decoration: none;
    transition: background 0.15s;
  }
  .page-link:hover, .page-link.active { background: #1a73e8; color: white; border-color: #1a73e8; }

  /* ================= RESPONSIVE ================= */

  /* Laptop / small desktop */
  @media (max-width: 1100px) {
    .dashboard-grid { grid-template-columns: 1fr; }
  }

  /* Tablet + phone: sidebar becomes a slide-in drawer */
  @media (max-width: 900px) {
    .stats-grid { grid-template-columns: repeat(2, 1fr); }
    .menu-toggle { display: inline-flex; }

    .sidebar {
      position: fixed;
      top: 30px; left: 0; bottom: 0;
      height: auto;
      width: 250px;
      max-width: 85vw;
      z-index: 60;
      transform: translateX(-100%);
      transition: transform 0.25s ease;
    }
    .sidebar.open { transform: translateX(0); box-shadow: 6px 0 24px rgba(0,0,0,0.25); }
    .sidebar-backdrop.show { display: block; }
    body.no-scroll { overflow: hidden; }

    /* undo the short-screen shrinking inside the drawer */
    .sidebar .nav-item { padding: 12px 18px; font-size: 15px; }
    .sidebar-logo img { width: 110px !important; }

    .topbar { padding: 0 14px; }
    .page-header { padding: 10px 16px; }
    .page-header h1 { font-size: 19px; }
    .page-body { padding: 16px; }
  }

  /* Phone */
  @media (max-width: 600px) {
    .page-header h1 { font-size: 17px; }
    .admin-name { display: none; }
    .page-body { padding: 12px; }

    .stats-grid { grid-template-columns: 1fr; gap: 12px; }
    .stat-card { padding: 14px 16px; }

    .card-header { padding: 14px 16px 12px; flex-wrap: wrap; gap: 8px; }
    .card-header h2 { font-size: 16px; }

    /* keep table columns readable; the card scrolls sideways */
    .card-body table { min-width: 640px; }
    thead th, tbody td { padding: 10px 12px; }

    .activity-item { padding: 12px 14px; flex-wrap: wrap; }

    .modal-body { padding: 18px; }
    .modal-footer { padding: 0 18px 18px; flex-wrap: wrap; }
    .modal-footer .btn { flex: 1; justify-content: center; }
    .radio-group { gap: 12px; }

    /* 16px stops iPhones from auto-zooming when a field is tapped */
    .form-control { font-size: 16px; }
  }

  /* ================= PER-PAGE RESPONSIVE FIXES =================
     These target the inline layouts / page styles used by the other admin
     pages, so those files don't need to be edited. */

  /* Settings (inline 2-column grids) -> 1 column on tablet/phone */
  @media (max-width: 700px) {
    .page-body div[style*="grid-template-columns:1fr 1fr"] { grid-template-columns: 1fr !important; }
  }

  /* Filter forms (complaints, announcements) wrap on phones */
  @media (max-width: 600px) {
    .card-body form[method="GET"],
    .page-body > div > form[method="GET"] { flex-wrap: wrap; width: 100%; }
    .card-body form[method="GET"] > .form-control,
    .page-body > div > form[method="GET"] > .form-control { flex: 1 1 100%; max-width: 100% !important; }
    .card-body form[method="GET"] > .btn,
    .page-body > div > form[method="GET"] > .btn { flex: 1 1 auto; justify-content: center; }
    .card-body form[method="GET"] > span { margin-left: 0 !important; width: 100%; }
  }

  /* Announcements: header row + card rows stack on phones */
  @media (max-width: 600px) {
    .page-body div[style*="justify-content:space-between;align-items:center;margin-bottom:20px"] { flex-wrap: wrap; gap: 12px; }
    .page-body div[style*="justify-content:space-between;align-items:flex-start;gap:16px"] { flex-wrap: wrap; }
    .page-body [style*="margin-left:48px"] { margin-left: 0 !important; }
    .page-body p[style*="margin:10px 0 12px 48px"] { margin-left: 0 !important; word-break: break-word; }
  }

  /* Driver approvals */
  .dc-actions { flex-wrap: wrap; }
  @media (max-width: 480px) {
    .dm-rows { grid-template-columns: 1fr !important; gap: 2px 0 !important; }
    .dm-rows .k { margin-top: 8px; font-size: 12px; }
  }

  /* Feedback */
  .fb-tabs { flex-wrap: wrap; }
  .fb-pager { flex-wrap: wrap; gap: 10px; }
  @media (max-width: 600px) {
    .fb-filters .form-group { flex: 1 1 100%; }
    .fb-filters .form-group .form-control { width: 100%; }
    .fb-pad { padding: 14px 16px 18px; }
  }

  /* Reports */
  @media (max-width: 900px) {
    .analytics-grid { grid-template-columns: 1fr !important; }
  }
  @media (max-width: 600px) {
    .filter-bar { padding: 14px; }
    .filter-bar form { width: 100%; }
    .filter-period-label { margin-left: 0 !important; width: 100%; }
    .print-btn { width: 100%; justify-content: center; }
    .rpt-card-header { padding: 18px 16px 0 16px; }
    .rpt-card-body { padding: 16px; }
    .bar-label { width: 96px !important; font-size: 11px; }
    .donut-wrap { flex-wrap: wrap; gap: 16px; justify-content: center; }
    .stat-card { padding: 16px; }
  }
  @media print {
    .sidebar-backdrop, .menu-toggle { display: none !important; }
  }
</style>
</head>
<body>
<div class="topbar">For Admin</div>
<div class="layout">
  <div class="sidebar-backdrop" id="sidebarBackdrop"></div>

  <!-- SIDEBAR -->
  <aside class="sidebar">
    <div class="sidebar-logo" style="justify-content:center;">
      <img src="../assets/logo.png" alt="BiMAP Logo" style="width:110px;object-fit:contain;filter:drop-shadow(0 2px 6px rgba(0,0,0,0.18));">
    </div>
    <nav class="sidebar-nav">
      <a href="dashboard.php" class="nav-item <?= ($active_nav??'') === 'dashboard' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 13h8V3H3v10zm0 8h8v-6H3v6zm10 0h8V11h-8v10zm0-18v6h8V3h-8z"/></svg>
        Dashboard
      </a>
      <a href="driver_approvals.php" class="nav-item <?= ($active_nav??'') === 'driver_approvals' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M9 16.17L4.83 12l-1.42 1.41L9 19 21 7l-1.41-1.41z"/></svg>
        Driver Approvals
        <?php if ($pendingDriverCount > 0): ?>
          <span class="nav-badge"><?= $pendingDriverCount > 9 ? '9+' : $pendingDriverCount ?></span>
        <?php endif; ?>
      </a>
      <a href="messages.php" class="nav-item <?= ($active_nav??'') === 'messages' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M20 2H4c-1.1 0-2 .9-2 2v18l4-4h14c1.1 0 2-.9 2-2V4c0-1.1-.9-2-2-2z"/></svg>
        Messages
        <?php if ($unreadMessagesCount > 0): ?>
          <span class="nav-badge"><?= $unreadMessagesCount > 9 ? '9+' : $unreadMessagesCount ?></span>
        <?php endif; ?>
      </a>
      <a href="complaints.php" class="nav-item <?= ($active_nav??'') === 'complaints' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm1 15h-2v-2h2v2zm0-4h-2V7h2v6z"/></svg>
        Complaints
      </a>
      <a href="announcements.php" class="nav-item <?= ($active_nav??'') === 'announcements' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M18 11v2H6v-2H4v2c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2v-2h-2zM12 2L6.5 8H10v7h4V8h3.5L12 2z"/></svg>
        Announcements
      </a>
      <a href="reports.php" class="nav-item <?= ($active_nav??'') === 'reports' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M19 3H5c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm-5 14H7v-2h7v2zm3-4H7v-2h10v2zm0-4H7V7h10v2z"/></svg>
        Reports
      </a>
      <a href="schedule.php" class="nav-item <?= ($active_nav??'') === 'schedule' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M19 3h-1V1h-2v2H8V1H6v2H5c-1.11 0-1.99.9-1.99 2L3 19c0 1.1.89 2 2 2h14c1.1 0 2-.9 2-2V5c0-1.1-.9-2-2-2zm0 16H5V8h14v11zM7 10h5v5H7z"/></svg>
        Schedule
      </a>
      <a href="feedback.php" class="nav-item <?= ($active_nav??'') === 'feedback' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M1 21h4V9H1v12zm22-11c0-1.1-.9-2-2-2h-6.31l.95-4.57.03-.32c0-.41-.17-.79-.44-1.06L14.17 1 7.59 7.59C7.22 7.95 7 8.45 7 9v10c0 1.1.9 2 2 2h9c.83 0 1.54-.5 1.84-1.22l3.02-7.05c.09-.23.14-.47.14-.73v-2z"/></svg>
        Feedback
      </a>
      <a href="landing_content.php" class="nav-item <?= ($active_nav??'') === 'landing' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M14 2H6c-1.1 0-2 .9-2 2v16c0 1.1.9 2 2 2h12c1.1 0 2-.9 2-2V8l-6-6zm2 16H8v-2h8v2zm0-4H8v-2h8v2zm-3-5V3.5L18.5 9H13z"/></svg>
        Landing Page
      </a>
      <a href="settings.php" class="nav-item <?= ($active_nav??'') === 'settings' ? 'active' : '' ?>">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M19.14 12.94c.04-.3.06-.61.06-.94s-.02-.64-.07-.94l2.03-1.58c.18-.14.23-.41.12-.61l-1.92-3.32c-.12-.22-.37-.29-.59-.22l-2.39.96c-.5-.38-1.03-.7-1.62-.94l-.36-2.54c-.04-.24-.24-.41-.48-.41h-3.84c-.24 0-.43.17-.47.41l-.36 2.54c-.59.24-1.13.57-1.62.94l-2.39-.96c-.22-.08-.47 0-.59.22L2.74 8.87c-.12.21-.08.47.12.61l2.03 1.58c-.05.3-.09.63-.09.94s.02.64.07.94l-2.03 1.58c-.18.14-.23.41-.12.61l1.92 3.32c.12.22.37.29.59.22l2.39-.96c.5.38 1.03.7 1.62.94l.36 2.54c.05.24.24.41.48.41h3.84c.24 0 .44-.17.47-.41l.36-2.54c.59-.24 1.13-.56 1.62-.94l2.39.96c.22.08.47 0 .59-.22l1.92-3.32c.12-.22.07-.47-.12-.61l-2.01-1.58zM12 15.6c-1.98 0-3.6-1.62-3.6-3.6s1.62-3.6 3.6-3.6 3.6 1.62 3.6 3.6-1.62 3.6-3.6 3.6z"/></svg>
        Settings
      </a>
    </nav>
    <div class="nav-logout">
      <a href="logout.php" class="nav-item">
        <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M17 7l-1.41 1.41L18.17 11H8v2h10.17l-2.58 2.58L17 17l5-5zM4 5h8V3H4c-1.1 0-2 .9-2 2v14c0 1.1.9 2 2 2h8v-2H4V5z"/></svg>
        Logout
      </a>
    </div>
  </aside>

  <!-- MAIN -->
  <div class="main-content">
    <header class="page-header">
      <div class="header-left">
        <button type="button" class="menu-toggle" id="menuToggle" aria-label="Open menu">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="currentColor"><path d="M3 18h18v-2H3v2zm0-5h18v-2H3v2zm0-7v2h18V6H3z"/></svg>
        </button>
        <h1><?= htmlspecialchars($page_title ?? 'Admin Dashboard') ?></h1>
      </div>
      <div class="admin-info">
        <div class="bell">
          <svg width="22" height="22" viewBox="0 0 24 24" fill="#555"><path d="M12 22c1.1 0 2-.9 2-2h-4c0 1.1.9 2 2 2zm6-6V11c0-3.07-1.63-5.64-4.5-6.32V4c0-.83-.67-1.5-1.5-1.5s-1.5.67-1.5 1.5v.68C7.64 5.36 6 7.92 6 11v5l-2 2v1h16v-1l-2-2z"/></svg>
        </div>
        <span class="admin-name"><?= htmlspecialchars($_SESSION['admin_name'] ?? 'Admin') ?></span>
        <a href="settings.php" class="admin-avatar" title="Account Settings">
          <?php if (!empty($_SESSION['admin_pic'])): ?>
            <!-- admin_pic is a base64 data URI, so no "../" prefix here. -->
            <img src="<?= htmlspecialchars($_SESSION['admin_pic']) ?>" alt="Profile picture">
          <?php else: ?>
            <svg width="20" height="20" viewBox="0 0 24 24" fill="#888"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg>
          <?php endif; ?>
        </a>
      </div>
    </header>
    <div class="page-body">
