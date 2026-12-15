<?php
declare(strict_types=1);

if (!function_exists('e')) {
    function e(string $v): string
    {
        return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

$months = ['Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug'];
$sheet = [
    ['name' => 'Nakato A.', 'room' => 'B04', 'paid' => [true, true, false, false, false, false], 'balance' => 1050000],
    ['name' => 'Mukasa J.', 'room' => 'B07', 'paid' => [true, true, true, true, true, false], 'balance' => 350000],
    ['name' => 'Auma G.', 'room' => 'B02', 'paid' => [true, true, true, true, true, true], 'balance' => 0],
];

$total     = array_sum(array_column($sheet, 'balance'));
$tenants   = count($sheet);
$cells     = $tenants * count($months);
$paidCells = 0;
$perMonth  = array_fill(0, count($months), 0);
foreach ($sheet as $row) {
    foreach ($row['paid'] as $i => $p) {
        if ($p) {
            $paidCells++;
            $perMonth[$i]++;
        }
    }
}
$openCells = $cells - $paidCells;
$rate      = (int) round($paidCells / max(1, $cells) * 100);
$maxMonth  = max(1, max($perMonth));

$check = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>';
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Urbahan · Rent and repairs for landlords</title>
  <meta name="description" content="One rent sheet per property: months owed by each tenant, and repairs handed to a named member of staff.">
  <meta name="theme-color" content="#111827">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --navy:#111827; --navy-2:#1b2434; --navy-3:#263145;
      --yellow:#F6D94C; --yellow-d:#e8c92f;
      --bg:#F8FAFC; --white:#FFFFFF; --slate:#64748B;
      --slate-l:#94A3B8;            /* slate tint, only for text on navy */
      --line:#E2E8F0;
      --r:20px; --r-sm:12px;
      --shadow:0 1px 2px rgba(17,24,39,.05),0 10px 30px -12px rgba(17,24,39,.14);
      --shadow-lg:0 2px 4px rgba(17,24,39,.08),0 40px 80px -24px rgba(0,0,0,.55);
      --font:"Inter",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
    }
    *{box-sizing:border-box;margin:0;padding:0}
    html{scroll-behavior:smooth}
    body{font-family:var(--font);background:var(--bg);color:var(--navy);-webkit-font-smoothing:antialiased;line-height:1.55}
    a{color:inherit;text-decoration:none}
    svg{display:block;max-width:100%}
    .wrap{max-width:1200px;margin:0 auto;padding:0 24px}
    .tnum{font-variant-numeric:tabular-nums}

    /* buttons */
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:0 20px;border-radius:12px;font:600 .92rem var(--font);border:1px solid transparent;cursor:pointer;transition:transform .18s,background .18s,box-shadow .18s,border-color .18s}
    .btn:focus-visible,a:focus-visible{outline:3px solid var(--yellow);outline-offset:3px}
    .btn svg{width:16px;height:16px;fill:none;stroke:currentColor;stroke-width:2;stroke-linecap:round;stroke-linejoin:round}
    .btn-yellow{background:var(--yellow);color:var(--navy)}
    .btn-yellow:hover{background:var(--yellow-d);transform:translateY(-1px);box-shadow:0 12px 26px -12px rgba(246,217,76,.8)}
    .btn-outline{background:transparent;color:#fff;border-color:rgba(255,255,255,.22)}
    .btn-outline:hover{background:rgba(255,255,255,.07);border-color:rgba(255,255,255,.4)}
    .btn-navy{background:var(--navy);color:#fff}
    .btn-navy:hover{background:var(--navy-3);transform:translateY(-1px)}
    .btn-lg{min-height:54px;padding:0 28px;font-size:1rem}

    /* nav + hero (navy) */
    .dark{background:var(--navy);color:#fff}
    .top{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:20px 0}
    .brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:1.2rem;letter-spacing:-.02em}
    .mark{width:38px;height:38px;border-radius:10px;background:var(--yellow);color:var(--navy);display:grid;place-items:center;font-weight:800;overflow:hidden}
    .mark img{width:24px;height:24px;object-fit:contain}
    .links{display:flex;gap:28px;font-size:.92rem;font-weight:500;color:var(--slate-l)}
    .links a:hover{color:#fff}
    .nav{display:flex;align-items:center;gap:8px}
    .nav .signin{padding:0 16px;color:#fff;font-weight:600;font-size:.92rem;min-height:44px;display:inline-flex;align-items:center;border-radius:12px}
    .nav .signin:hover{background:rgba(255,255,255,.07)}

    .hero{position:relative;overflow:hidden;padding-bottom:0}
    .hero::before{content:"";position:absolute;inset:-20% -10% auto auto;width:640px;height:640px;border-radius:50%;background:radial-gradient(circle,rgba(246,217,76,.14),transparent 65%);pointer-events:none}
    .hero-copy{position:relative;text-align:center;max-width:820px;margin:0 auto;padding:56px 0 44px}
    .badge{display:inline-flex;align-items:center;gap:8px;padding:6px 14px;border-radius:999px;background:var(--navy-2);border:1px solid var(--navy-3);font-size:.8rem;font-weight:500;color:var(--slate-l)}
    .badge i{width:7px;height:7px;border-radius:50%;background:var(--yellow);box-shadow:0 0 0 4px rgba(246,217,76,.2)}
    h1{font-weight:800;font-size:clamp(2.4rem,5.6vw,4.4rem);line-height:1.04;letter-spacing:-.04em;margin-top:22px;color:#fff}
    h1 mark{background:none;color:var(--yellow)}
    .lede{margin:22px auto 0;max-width:600px;color:var(--slate-l);font-size:1.1rem;line-height:1.65}
    .cta-row{display:flex;flex-wrap:wrap;justify-content:center;gap:12px;margin-top:30px}
    .note{margin-top:14px;font-size:.8rem;color:var(--slate-l)}

    /* dashboard mockup */
    .shot{position:relative;max-width:1060px;margin:0 auto;border-radius:18px 18px 0 0;background:var(--white);box-shadow:var(--shadow-lg);overflow:hidden;color:var(--navy);border:1px solid rgba(255,255,255,.08);border-bottom:0}
    .shot-bar{display:flex;align-items:center;gap:7px;padding:12px 16px;background:var(--bg);border-bottom:1px solid var(--line)}
    .shot-bar i{width:10px;height:10px;border-radius:50%;background:#CBD5E1}
    .shot-bar span{margin-left:12px;padding:3px 14px;border-radius:8px;background:var(--white);border:1px solid var(--line);font-size:.72rem;color:var(--slate)}
    .shot-body{display:grid;grid-template-columns:190px minmax(0,1fr)}
    .side{background:var(--navy);padding:18px 14px;display:flex;flex-direction:column;gap:4px;font-size:.8rem;color:var(--slate-l)}
    .side b{display:flex;align-items:center;gap:8px;color:#fff;font-size:.95rem;margin-bottom:14px;padding:0 8px}
    .side b em{width:22px;height:22px;border-radius:6px;background:var(--yellow);color:var(--navy);font-style:normal;display:grid;place-items:center;font-size:.72rem;font-weight:800}
    .side span{padding:9px 10px;border-radius:8px;font-weight:500}
    .side span.on{background:var(--navy-3);color:#fff;box-shadow:inset 3px 0 0 var(--yellow)}
    .main{padding:20px 22px 26px;background:var(--bg);min-width:0;text-align:left}
    .main-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
    .main-head h3{font-size:1.05rem;font-weight:700;letter-spacing:-.02em}
    .main-head small{font-size:.74rem;color:var(--slate)}
    .kpi-row{display:grid;grid-template-columns:repeat(3,1fr);gap:12px;margin-top:16px}
    .kpi{background:var(--white);border:1px solid var(--line);border-radius:14px;padding:14px 16px;box-shadow:var(--shadow)}
    .kpi small{font-size:.72rem;color:var(--slate)}
    .kpi strong{display:block;font-size:1.55rem;font-weight:700;letter-spacing:-.03em;margin-top:2px}
    .kpi.hl{background:var(--navy);border-color:var(--navy)}
    .kpi.hl small{color:var(--slate-l)}
    .kpi.hl strong{color:var(--yellow)}
    .grid2{display:grid;grid-template-columns:minmax(0,1.6fr) minmax(0,1fr);gap:12px;margin-top:12px}
    .mini{background:var(--white);border:1px solid var(--line);border-radius:14px;padding:14px 16px;box-shadow:var(--shadow);min-width:0}
    .mini h4{font-size:.78rem;font-weight:600}
    .mini table{width:100%;border-collapse:collapse;font-size:.76rem;margin-top:8px}
    .mini td,.mini th{padding:8px 4px;text-align:center;border-top:1px solid var(--line)}
    .mini th{font-weight:500;color:var(--slate);border-top:0;font-size:.68rem}
    .mini td:first-child,.mini th:first-child{text-align:left}
    .mini td:last-child,.mini th:last-child{text-align:right;font-weight:600}
    .chip{width:18px;height:18px;border-radius:6px;margin:0 auto;display:grid;place-items:center;background:var(--bg);box-shadow:inset 0 0 0 1px #CBD5E1}
    .chip.ok{background:var(--navy);box-shadow:none}
    .chip svg{width:10px;height:10px;stroke:var(--yellow);fill:none;stroke-width:3;stroke-linecap:round;stroke-linejoin:round}
    .bars{display:flex;align-items:flex-end;gap:7px;height:96px;margin-top:12px}
    .bars i{flex:1;background:var(--line);border-radius:4px 4px 0 0;transform-origin:bottom;animation:grow .7s cubic-bezier(.2,.7,.2,1) both}
    .bars i.y{background:var(--yellow)}
    .bar-lbl{display:flex;gap:7px;margin-top:6px;font-size:.62rem;color:var(--slate)}
    .bar-lbl span{flex:1;text-align:center}
    @keyframes grow{from{transform:scaleY(.05);opacity:0}to{transform:scaleY(1);opacity:1}}

    /* sections */
    section{padding:72px 0}
    .sec-head{max-width:640px;margin-bottom:36px}
    .sec-head.center{margin-left:auto;margin-right:auto;text-align:center}
    .kicker{display:inline-block;font-size:.8rem;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:var(--navy);padding-bottom:6px;border-bottom:3px solid var(--yellow)}
    h2{font-weight:800;font-size:clamp(1.8rem,3.4vw,2.7rem);letter-spacing:-.035em;line-height:1.1;margin-top:14px;color:var(--navy)}
    .sec-head p{margin-top:14px;color:var(--slate);font-size:1.02rem}

    .features{display:grid;grid-template-columns:repeat(3,1fr);gap:20px}
    .card{background:var(--white);border:1px solid var(--line);border-radius:var(--r);padding:28px;box-shadow:var(--shadow);transition:transform .2s,box-shadow .2s}
    .card:hover{transform:translateY(-4px);box-shadow:0 2px 4px rgba(17,24,39,.06),0 24px 48px -20px rgba(17,24,39,.22)}
    .ico{width:48px;height:48px;border-radius:14px;background:var(--navy);display:grid;place-items:center}
    .ico svg{width:22px;height:22px;fill:none;stroke:var(--yellow);stroke-width:1.8;stroke-linecap:round;stroke-linejoin:round}
    .card h3{font-size:1.15rem;font-weight:700;letter-spacing:-.02em;margin-top:20px}
    .card p{margin-top:8px;color:var(--slate);font-size:.95rem}

    .duo{display:grid;grid-template-columns:minmax(0,1.5fr) minmax(0,1fr);gap:20px}
    .panel{background:var(--white);border:1px solid var(--line);border-radius:var(--r);box-shadow:var(--shadow);overflow:hidden}
    .panel-head{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:8px;padding:18px 24px;border-bottom:1px solid var(--line)}
    .panel-head b{font-weight:700}
    .panel-head span{font-size:.8rem;color:var(--slate)}
    .tablewrap{overflow-x:auto}
    table.sheet{width:100%;border-collapse:collapse;font-size:.92rem;min-width:560px}
    .sheet th{font-size:.74rem;font-weight:600;color:var(--slate);padding:12px 8px;text-align:center;background:var(--bg)}
    .sheet th:first-child{text-align:left;padding-left:24px}
    .sheet th:last-child{text-align:right;padding-right:24px}
    .sheet td{padding:14px 8px;text-align:center;border-top:1px solid var(--line)}
    .sheet td:first-child{text-align:left;padding-left:24px;font-weight:600}
    .sheet td:last-child{text-align:right;padding-right:24px;font-weight:700}
    .sheet .rm{margin-left:6px;font-size:.74rem;color:var(--slate);font-weight:400}
    .sheet .chip{width:22px;height:22px}
    .sheet .chip svg{width:12px;height:12px}
    .sheet tfoot td{background:var(--navy);color:#fff;border-top:0;padding-top:18px;padding-bottom:18px}
    .sheet tfoot .lbl{font-size:.74rem;text-transform:uppercase;letter-spacing:.08em;color:var(--slate-l);font-weight:600}
    .sheet tfoot .sum{font-size:1.4rem;color:var(--yellow);letter-spacing:-.02em}
    .callout{display:flex;gap:12px;padding:16px 24px;font-size:.86rem;color:var(--slate);border-top:1px solid var(--line)}
    .callout i{flex:none;width:9px;height:9px;border-radius:50%;background:var(--yellow);margin-top:7px;box-shadow:0 0 0 4px rgba(246,217,76,.28)}
    .block{background:var(--white);border:1px solid var(--line);border-radius:var(--r);box-shadow:var(--shadow);padding:30px}
    .block p.txt{margin-top:12px;color:var(--slate);font-size:.95rem;line-height:1.7}
    .list{margin-top:20px;list-style:none}
    .list li{display:flex;gap:12px;align-items:center;padding:13px 0;border-top:1px solid var(--line);font-size:.93rem;font-weight:500}
    .list li::before{content:"";width:8px;height:8px;border-radius:2px;background:var(--yellow);box-shadow:0 0 0 2px var(--navy);flex:none}

    .steps{display:grid;grid-template-columns:repeat(3,1fr);gap:20px;list-style:none}
    .step{background:var(--white);border:1px solid var(--line);border-radius:var(--r);padding:28px;box-shadow:var(--shadow);display:flex;flex-direction:column;gap:10px;min-height:230px}
    .step .n{font-size:3.2rem;font-weight:800;letter-spacing:-.05em;line-height:1;color:var(--navy)}
    .step h3{margin-top:auto;font-size:1.15rem;font-weight:700;letter-spacing:-.02em}
    .step p{color:var(--slate);font-size:.93rem}
    .step.cur{background:var(--navy);border-color:var(--navy);color:#fff}
    .step.cur .n{color:var(--yellow)}
    .step.cur p{color:var(--slate-l)}

    .repairs{display:grid;grid-template-columns:1fr 1fr;gap:20px;align-items:stretch}
    .ticket-wrap{background:var(--navy);color:#fff;border-radius:var(--r);padding:30px;box-shadow:var(--shadow-lg)}
    .ticket{background:var(--navy-2);border:1px solid var(--navy-3);border-radius:14px;padding:18px}
    .ticket-top{display:flex;align-items:center;justify-content:space-between;gap:10px}
    .pill{display:inline-flex;border-radius:999px;padding:3px 11px;font-size:.72rem;font-weight:700}
    .pill-warn{background:var(--yellow);color:var(--navy)}
    .pill-light{background:#fff;color:var(--navy)}
    .ticket p{margin-top:8px;font-size:.92rem;color:var(--slate-l)}
    .ticket-foot{display:flex;align-items:center;gap:10px;margin-top:14px;font-size:.82rem;color:var(--slate-l)}
    .flow{display:flex;gap:6px;margin-top:18px}
    .flow i{flex:1;height:5px;border-radius:3px;background:var(--navy-3)}
    .flow i.on{background:var(--yellow)}
    .flow-lbl{margin-top:10px;font-size:.74rem;color:var(--slate-l)}

    .cta{background:var(--navy);color:#fff;border-radius:28px;padding:56px;display:flex;flex-wrap:wrap;gap:28px;align-items:center;justify-content:space-between;position:relative;overflow:hidden}
    .cta::after{content:"";position:absolute;right:-60px;top:-90px;width:300px;height:300px;border-radius:50%;background:radial-gradient(circle,rgba(246,217,76,.28),transparent 70%)}
    .cta h2{color:#fff;max-width:620px;margin:0;position:relative;z-index:1}
    .cta h2 mark{background:none;color:var(--yellow)}
    .cta .cta-row{margin:0;position:relative;z-index:1}

    footer{background:var(--navy);color:var(--slate-l);font-size:.85rem;padding:36px 0}
    footer .wrap{display:flex;flex-wrap:wrap;justify-content:space-between;align-items:center;gap:12px}
    footer .brand{color:#fff;font-size:1.05rem}
    footer a:hover{color:var(--yellow)}

    @media (max-width:960px){
      .features,.steps,.repairs,.duo{grid-template-columns:1fr}
      .links{display:none}
      .shot-body{grid-template-columns:1fr}
      .side{display:none}
    }
    @media (max-width:620px){
      .wrap{padding:0 16px}
      .kpi-row,.grid2{grid-template-columns:1fr}
      .nav .signin{display:none}
      section{padding:52px 0}
      .cta{padding:32px 24px;border-radius:22px}
      .block,.card,.step,.ticket-wrap{padding:22px}
    }
    @media (prefers-reduced-motion:reduce){
      html{scroll-behavior:auto}
      *{animation:none!important;transition:none!important}
    }
  </style>
</head>
<body>

<!-- NAV + HERO -->
<div class="dark hero" id="overview">
  <div class="wrap">
    <header class="top">
      <a href="index.php" class="brand" aria-label="Urbahan home">
        <?php /* Standalone page: relative asset paths, it never loads the app bootstrap. */ ?>
        <span class="mark"><img src="assets/urbahan-logo.png" alt="" onerror="this.replaceWith(document.createTextNode('U'))"></span>
        <span>Urbahan</span>
      </a>
      <nav class="links" aria-label="Sections">
        <a href="#features">Features</a>
        <a href="#rent-sheet">Rent sheet</a>
        <a href="#repairs">Repairs</a>
        <a href="#steps">How it works</a>
      </nav>
      <nav class="nav" aria-label="Account">
        <a href="login.php" class="signin">Sign in</a>
        <a href="register.php" class="btn btn-yellow">Get Started</a>
      </nav>
    </header>

    <div class="hero-copy">
      <span class="badge"><i></i>Property management for landlords</span>
      <h1>Rent owed by month. <mark>Repairs owed to a person.</mark></h1>
      <p class="lede">
        Urbahan keeps the rent sheet for each property — every month a tenant lived there, what came in, what is still out —
        and moves a broken tap from the tenant's phone to the caretaker's own queue, with each step recorded.
      </p>
      <div class="cta-row">
        <a href="register.php" class="btn btn-yellow btn-lg">Get Started
          <svg viewBox="0 0 24 24"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
        </a>
        <a href="login.php" class="btn btn-outline btn-lg">Sign in</a>
      </div>
      <p class="note">Signing up names your first property. Rooms and tenants come next.</p>
    </div>

    <!-- dashboard screenshot -->
    <div class="shot" aria-hidden="true">
      <div class="shot-bar"><i></i><i></i><i></i><span>urbahan · Kiwatule Block B</span></div>
      <div class="shot-body">
        <div class="side">
          <b><em>U</em>Urbahan</b>
          <span class="on">Overview</span>
          <span>Rent sheet</span>
          <span>Tenants</span>
          <span>Repairs</span>
          <span>Reports</span>
        </div>
        <div class="main">
          <div class="main-head">
            <h3>Kiwatule Block B</h3>
            <small>6 months to August · UGX</small>
          </div>
          <div class="kpi-row tnum">
            <div class="kpi hl"><small>Outstanding</small><strong><?= number_format($total) ?></strong></div>
            <div class="kpi"><small>Rent collected</small><strong><?= $rate ?>%</strong></div>
            <div class="kpi"><small>Open months</small><strong><?= $openCells ?> <span style="font-size:.9rem;color:var(--slate);font-weight:500">of <?= $cells ?></span></strong></div>
          </div>
          <div class="grid2">
            <div class="mini">
              <h4>Rent sheet</h4>
              <table class="tnum">
                <thead><tr><th>Tenant</th><?php foreach ($months as $m): ?><th><?= e($m) ?></th><?php endforeach; ?><th>Balance</th></tr></thead>
                <tbody>
                <?php foreach ($sheet as $row): ?>
                  <tr>
                    <td><?= e($row['name']) ?></td>
                    <?php foreach ($row['paid'] as $paid): ?>
                      <td><span class="chip<?= $paid ? ' ok' : '' ?>"><?= $paid ? $check : '' ?></span></td>
                    <?php endforeach; ?>
                    <td><?= $row['balance'] > 0 ? number_format($row['balance']) : '—' ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
            <div class="mini">
              <h4>Tenants paid per month</h4>
              <div class="bars">
                <?php foreach ($perMonth as $i => $n): ?>
                  <i class="<?= $i === count($perMonth) - 1 ? 'y' : '' ?>" style="height:<?= max(12, (int) round($n / $maxMonth * 100)) ?>%;animation-delay:<?= $i * 70 ?>ms"></i>
                <?php endforeach; ?>
              </div>
              <div class="bar-lbl"><?php foreach ($months as $m): ?><span><?= e($m) ?></span><?php endforeach; ?></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </div>
</div>

<main>
  <!-- FEATURES -->
  <section id="features">
    <div class="wrap">
      <div class="sec-head center">
        <span class="kicker">Why Urbahan</span>
        <h2>Everything a landlord chases, in one place</h2>
        <p>Stop piecing rent from notebooks and repairs from phone calls.</p>
      </div>
      <div class="features">
        <article class="card">
          <div class="ico"><svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="16" rx="2"/><path d="M3 10h18M9 4v16"/></svg></div>
          <h3>A rent sheet per property</h3>
          <p>Every tenant, every month, paid or open. Balances come from the tenancy itself, not from guesswork.</p>
        </article>
        <article class="card">
          <div class="ico"><svg viewBox="0 0 24 24"><path d="M14.7 6.3a4 4 0 0 0 5 5l-9.4 9.4a2.1 2.1 0 0 1-3-3l9.4-9.4a4 4 0 0 0-2-2z"/></svg></div>
          <h3>Repairs with a name on them</h3>
          <p>Faults arrive with a photo, go to a named person, and the tenant hears about every step.</p>
        </article>
        <article class="card">
          <div class="ico"><svg viewBox="0 0 24 24"><path d="M12 3l8 3v6c0 4.5-3.2 8-8 9-4.8-1-8-4.5-8-9V6z"/><path d="M9 12l2 2 4-4"/></svg></div>
          <h3>Payments checked twice</h3>
          <p>Payments are recorded by one person and approved by another, so cleared money is always real money.</p>
        </article>
      </div>
    </div>
  </section>

  <!-- RENT SHEET -->
  <section id="rent-sheet" style="padding-top:0">
    <div class="wrap">
      <div class="sec-head">
        <span class="kicker">Rent sheet</span>
        <h2>Who owes, and for how many months</h2>
      </div>
      <div class="duo">
        <div class="panel">
          <div class="panel-head"><b>Kiwatule Block B</b><span>6 months to August</span></div>
          <div class="tablewrap">
            <table class="sheet">
              <thead>
                <tr>
                  <th scope="col">Tenant</th>
                  <?php foreach ($months as $m): ?><th scope="col"><?= e($m) ?></th><?php endforeach; ?>
                  <th scope="col">Balance</th>
                </tr>
              </thead>
              <tbody class="tnum">
                <?php foreach ($sheet as $row): ?>
                  <tr>
                    <td><?= e($row['name']) ?><span class="rm"><?= e($row['room']) ?></span></td>
                    <?php foreach ($row['paid'] as $paid): ?>
                      <td><span class="chip<?= $paid ? ' ok' : '' ?>" title="<?= $paid ? 'Paid' : 'Open' ?>"><?= $paid ? $check : '' ?></span></td>
                    <?php endforeach; ?>
                    <td style="<?= $row['balance'] > 0 ? '' : 'color:#CBD5E1;font-weight:400' ?>"><?= $row['balance'] > 0 ? number_format($row['balance']) : '—' ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <td colspan="<?= count($months) + 1 ?>" class="lbl">Outstanding (UGX)</td>
                  <td class="sum tnum"><?= number_format($total) ?></td>
                </tr>
              </tfoot>
            </table>
          </div>
          <div class="callout">
            <i></i>
            <p>Billing runs from move-in at the rent that applied then. A rent increase in August never rewrites March.</p>
          </div>
        </div>

        <div class="block">
          <span class="kicker">How it is built</span>
          <p class="txt">
            The sheet is built from the tenancy, not from the current month. Pending verifications are counted separately from money actually cleared,
            and a negotiated rent survives a room-wide increase.
          </p>
          <ul class="list">
            <li>Ageing buckets and a property ledger you can export</li>
            <li>Reminders quote the same figure the report shows</li>
            <li>Checkout settles arrears before the portal closes</li>
          </ul>
        </div>
      </div>
    </div>
  </section>

  <!-- STEPS -->
  <section id="steps" style="padding-top:0">
    <div class="wrap">
      <div class="sec-head">
        <span class="kicker">Getting started</span>
        <h2>Three steps, in order</h2>
      </div>
      <ol class="steps">
        <li class="step cur">
          <span class="n">01</span>
          <h3>Name the property</h3>
          <p>One account, one building or block. This is the sheet everything hangs off.</p>
        </li>
        <li class="step">
          <span class="n">02</span>
          <h3>Add its rooms</h3>
          <p>A001-A008 adds eight at once, with the rent they go for.</p>
        </li>
        <li class="step">
          <span class="n">03</span>
          <h3>Place tenants and collect</h3>
          <p>Each tenant gets portal access; payments are recorded, then approved by someone else.</p>
        </li>
      </ol>
    </div>
  </section>

  <!-- REPAIRS -->
  <section id="repairs" style="padding-top:0">
    <div class="wrap repairs">
      <div class="block">
        <span class="kicker">Repairs</span>
        <h2 style="font-size:clamp(1.7rem,3vw,2.3rem)">A repair with a name on it</h2>
        <p class="txt">
          The tenant reports the fault with a photo. You hand it to a property manager or rent collector; it appears in their own queue,
          they move it forward, and the tenant is told each time.
        </p>
      </div>
      <div class="ticket-wrap" aria-hidden="true">
        <div class="ticket">
          <div class="ticket-top">
            <b>#18 · Plumbing · B04</b>
            <span class="pill pill-warn">Urgent</span>
          </div>
          <p>Leaking elbow under the kitchen sink.</p>
          <div class="ticket-foot">
            <span class="pill pill-light">Assigned</span>
            <span>Ssemakula P. · property manager</span>
          </div>
          <div class="flow"><i class="on"></i><i class="on"></i><i></i><i></i></div>
          <p class="flow-lbl">Reported · Assigned · In progress · Resolved</p>
        </div>
      </div>
    </div>
  </section>

  <!-- CTA -->
  <section id="get-started" style="padding-top:0">
    <div class="wrap">
      <div class="cta">
        <h2>Start with one property. <mark>Add the next</mark> when it fills up.</h2>
        <div class="cta-row">
          <a href="register.php" class="btn btn-yellow btn-lg">Get Started</a>
          <a href="login.php" class="btn btn-outline btn-lg">Sign in</a>
        </div>
      </div>
    </div>
  </section>
</main>

<footer>
  <div class="wrap">
    <a href="index.php" class="brand"><span class="mark"><span>U</span></span><span>Urbahan</span></a>
    <p>Rent and maintenance for rental property · Kampala, Uganda</p>
    <p><a href="login.php">Sign in</a> · <a href="register.php">Create account</a></p>
  </div>
</footer>
</body>
</html>