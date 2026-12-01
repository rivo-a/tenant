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
$tickCount = 56;
$tickFill  = (int) round($rate / 100 * $tickCount);

/** One tower of the hero illustration (flat elevation with a shaded side face). */
function tower(int $x, int $base, int $w, int $h, int $cols, int $rows, int $d = 22): string
{
    $top = $base - $h;
    $o  = sprintf('<polygon points="%d,%d %d,%d %d,%d %d,%d" fill="#0f0f10"/>', $x + $w, $top, $x + $w + $d, $top - 8, $x + $w + $d, $base - 8, $x + $w, $base);
    $o .= sprintf('<rect x="%d" y="%d" width="%d" height="%d" fill="#fbfbfb" stroke="#0f0f10" stroke-width="3"/>', $x, $top, $w, $h);
    $o .= sprintf('<rect x="%d" y="%d" width="%d" height="9" fill="#0f0f10"/>', $x - 4, $top - 9, $w + 8 + $d);
    $pad   = 10;
    $cellW = ($w - 2 * $pad) / $cols;
    $cellH = ($h - 30 - $pad) / $rows;
    for ($r = 0; $r < $rows; $r++) {
        for ($c = 0; $c < $cols; $c++) {
            $lit  = (($r * 7 + $c * 3 + $w) % 13) === 0;
            $fill = $lit ? '#f6d94c' : '#22262c';
            $o .= sprintf(
                '<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1" fill="%s"%s/>',
                $x + $pad + $c * $cellW + 2,
                $top + 22 + $r * $cellH + 2,
                $cellW - 4,
                $cellH - 6,
                $fill,
                $lit ? ' opacity=".9"' : ''
            );
        }
    }
    for ($r = 0; $r < $rows; $r++) {
        $o .= sprintf('<rect x="%d" y="%.1f" width="%d" height="%.1f" fill="#2b2f36"/>', $x + $w + 6, $top + 24 + $r * $cellH - 3, $d - 12, $cellH - 7);
    }
    return $o;
}

function tree(int $x, int $base): string
{
    return sprintf(
        '<ellipse cx="%d" cy="%d" rx="6" ry="24" fill="#161616"/><circle cx="%d" cy="%d" r="2.4" fill="#f6d94c"/>',
        $x, $base - 22, $x, $base + 1
    );
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Urbahan · Rent and repairs for landlords</title>
  <meta name="description" content="One rent sheet per property: months owed by each tenant, and repairs handed to a named member of staff.">
  <meta name="theme-color" content="#ececec">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter+Tight:wght@400;500;600;700&display=swap" rel="stylesheet">
  <style>
    :root{
      --bg:#ececec; --card:#fff; --ink:#0b0b0c; --mute:#6c6c70; --soft:#f4f4f4; --line:#e6e6e6;
      --acc:#f6d94c; --r:20px; --r-sm:12px;
      --font:"Inter Tight",ui-sans-serif,system-ui,-apple-system,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
    }
    *{box-sizing:border-box;margin:0;padding:0}
    html{scroll-behavior:smooth}
    body{font-family:var(--font);background:var(--bg);color:var(--ink);-webkit-font-smoothing:antialiased;line-height:1.5;min-height:100vh}
    a{color:inherit;text-decoration:none}
    img,svg{display:block;max-width:100%}
    .wrap{max-width:1320px;margin:0 auto;padding:0 20px}
    .tnum{font-variant-numeric:tabular-nums}

    /* header */
    .top{display:flex;align-items:center;justify-content:space-between;gap:16px;padding:22px 0 8px}
    .brand{display:flex;align-items:center;gap:10px;font-weight:700;font-size:1.15rem;letter-spacing:-.02em}
    .brand .mark{width:40px;height:40px;border-radius:10px;background:var(--ink);color:#fff;display:grid;place-items:center;font-weight:700;font-size:1.05rem;overflow:hidden}
    .brand .mark img{width:26px;height:26px;object-fit:contain}
    .nav{display:flex;align-items:center;gap:8px}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;min-height:44px;padding:0 20px;border-radius:12px;font-weight:600;font-size:.92rem;letter-spacing:-.005em;border:1px solid transparent;cursor:pointer;transition:transform .18s ease,background .18s ease,box-shadow .18s ease,border-color .18s ease}
    .btn:focus-visible,.rail a:focus-visible{outline:3px solid var(--acc);outline-offset:2px}
    .btn-dark{background:var(--ink);color:#fff}
    .btn-dark:hover{background:#26262a;transform:translateY(-1px);box-shadow:0 10px 24px -10px rgba(0,0,0,.5)}
    .btn-ghost{background:rgba(255,255,255,.7);border-color:var(--line);color:var(--ink)}
    .btn-ghost:hover{background:#fff;border-color:#cfcfcf}
    .btn-acc{background:var(--acc);color:var(--ink)}
    .btn-acc:hover{transform:translateY(-1px);box-shadow:0 10px 24px -10px rgba(246,217,76,.9)}
    .btn-lg{min-height:52px;padding:0 26px;font-size:.98rem}
    .btn svg{width:16px;height:16px}

    /* hero */
    .hero{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:16px;padding:12px 0 24px;align-items:start}
    .stage{position:relative;display:grid;grid-template-columns:56px minmax(0,1fr);gap:20px;padding:8px 8px 0 0}
    .rail{display:flex;flex-direction:column;gap:8px;padding:8px;background:var(--card);border-radius:14px;align-self:start;position:sticky;top:16px}
    .rail a{width:40px;height:40px;border-radius:10px;display:grid;place-items:center;color:var(--ink);transition:background .18s,color .18s}
    .rail a:hover{background:var(--soft)}
    .rail a.on{background:var(--ink);color:#fff}
    .rail svg{width:18px;height:18px;fill:none;stroke:currentColor;stroke-width:1.7;stroke-linecap:round;stroke-linejoin:round}
    .stage-main{display:flex;flex-direction:column;align-items:center;text-align:center;min-width:0}
    .eyebrow{font-size:.9rem;color:var(--mute);margin-top:18px;letter-spacing:.01em}
    h1{font-weight:400;font-size:clamp(2.7rem,6.3vw,5.6rem);line-height:.98;letter-spacing:-.045em;margin-top:10px}
    h1 b{font-weight:500}
    .lede{max-width:560px;margin-top:22px;color:var(--mute);font-size:1.05rem;line-height:1.6}
    .cta-row{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;margin-top:26px}
    .note{margin-top:12px;font-size:.78rem;color:var(--mute)}
    .scene{width:100%;max-width:620px;margin-top:10px}
    .scene svg{width:100%;height:auto;filter:drop-shadow(0 30px 26px rgba(0,0,0,.12))}
    .kpis{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;width:100%;margin-top:6px;padding:20px 0 6px;text-align:left}
    .kpi{display:flex;align-items:flex-end;gap:12px;min-width:0}
    .kpi strong{font-weight:400;font-size:clamp(2.2rem,4vw,3.4rem);line-height:.95;letter-spacing:-.045em}
    .kpi span{display:block;font-size:.8rem;line-height:1.3;color:var(--mute);padding-bottom:4px}
    .kpi span em{display:block;font-style:normal;color:var(--ink);font-weight:500}

    /* dashboard cards */
    .stack{display:flex;flex-direction:column;gap:12px}
    .card{background:var(--card);border-radius:var(--r);padding:20px 22px;position:relative}
    .card h3{font-weight:400;font-size:.88rem;color:var(--mute)}
    .card .dots{position:absolute;top:16px;right:20px;color:var(--ink);letter-spacing:2px;font-weight:700;line-height:1}
    .big{font-weight:400;font-size:clamp(2.4rem,3.6vw,3.2rem);letter-spacing:-.045em;line-height:1}
    .big small{font-size:.62em;letter-spacing:-.03em}
    .sub{font-size:.72rem;color:var(--mute);margin-top:6px}
    .card-port{padding-top:22px;padding-bottom:18px}
    .card-port .big{margin-top:30px}
    .card-dark{background:#000;color:#fff}
    .card-dark h3,.card-dark .sub{color:#a8a8ad}
    .card-dark .dots{color:#fff}
    .vel{display:flex;align-items:flex-end;justify-content:space-between;gap:12px;margin-top:20px}
    .vel .meta{display:grid;grid-template-columns:auto auto;gap:2px 22px;font-size:.7rem;color:#8d8d92;text-align:right}
    .vel .meta b{color:#fff;font-weight:500}
    .ticks{display:flex;gap:3px;height:34px;align-items:stretch;margin-top:16px}
    .ticks i{flex:1;border-radius:1px;background:#3a3a3d;transform-origin:bottom;animation:grow .7s cubic-bezier(.2,.7,.2,1) both}
    .ticks i.f{background:#f2f2f2}
    .ticks i.y{background:var(--acc)}
    .sold{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;margin-top:18px}
    .bars{display:flex;align-items:flex-end;gap:6px;height:44px;flex:1;max-width:190px}
    .bars i{flex:1;background:#e9e9e9;border-radius:2px;transform-origin:bottom;animation:grow .7s cubic-bezier(.2,.7,.2,1) both}
    .bars i.y{background:var(--acc)}
    .arcs{margin-top:10px}
    .arcs svg{width:100%;height:auto;overflow:visible}
    .arcs-foot{display:flex;align-items:flex-end;justify-content:space-between;font-size:.7rem;color:var(--ink);margin-top:-6px}
    .arcs-foot .pct{font-size:2.5rem;letter-spacing:-.045em;line-height:1}
    @keyframes grow{from{transform:scaleY(.05);opacity:0}to{transform:scaleY(1);opacity:1}}

    /* sections */
    section{padding:28px 0}
    .sec-head{display:flex;flex-wrap:wrap;align-items:flex-end;justify-content:space-between;gap:12px;margin-bottom:22px}
    .kicker{font-size:.85rem;color:var(--mute)}
    h2{font-weight:400;font-size:clamp(1.9rem,3.6vw,3rem);letter-spacing:-.04em;line-height:1.02;margin-top:6px}
    .panel{background:var(--card);border-radius:var(--r);overflow:hidden}
    .panel-head{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:8px;padding:18px 24px;border-bottom:1px solid var(--line)}
    .panel-head p:first-child{font-weight:600;letter-spacing:-.01em}
    .panel-head p+p{font-size:.78rem;color:var(--mute)}
    .tablewrap{overflow-x:auto}
    table{width:100%;border-collapse:collapse;font-size:.92rem;min-width:560px}
    th{font-size:.74rem;font-weight:500;color:var(--mute);padding:12px 8px;text-align:center}
    th:first-child{text-align:left;padding-left:24px}
    th:last-child{text-align:right;padding-right:24px}
    td{padding:14px 8px;text-align:center;border-top:1px solid var(--line)}
    td:first-child{text-align:left;padding-left:24px}
    td:last-child{text-align:right;padding-right:24px;font-weight:600}
    td .rm{margin-left:6px;font-size:.74rem;color:var(--mute)}
    .chip{width:22px;height:22px;border-radius:7px;margin:0 auto;display:grid;place-items:center;background:var(--soft);box-shadow:inset 0 0 0 1px #dcdcdc}
    .chip.ok{background:var(--ink);box-shadow:none}
    .chip.ok svg{width:12px;height:12px;stroke:#fff;fill:none;stroke-width:2.4;stroke-linecap:round;stroke-linejoin:round}
    tfoot td{background:var(--soft);padding-top:18px;padding-bottom:18px}
    tfoot .lbl{font-size:.74rem;text-transform:uppercase;letter-spacing:.08em;color:var(--mute);font-weight:600;text-align:left}
    tfoot .sum{font-size:1.5rem;letter-spacing:-.03em}
    .callout{display:flex;gap:12px;align-items:flex-start;padding:16px 24px;border-top:1px solid var(--line);font-size:.85rem;color:var(--mute)}
    .callout i{flex:none;width:9px;height:9px;border-radius:50%;background:var(--acc);margin-top:7px;box-shadow:0 0 0 4px rgba(246,217,76,.3)}

    .steps{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
    .step{background:var(--card);border-radius:var(--r);padding:24px;display:flex;flex-direction:column;gap:10px;min-height:220px;transition:transform .2s ease,box-shadow .2s ease}
    .step:hover{transform:translateY(-3px);box-shadow:0 18px 40px -24px rgba(0,0,0,.35)}
    .step .n{font-size:4rem;letter-spacing:-.06em;line-height:.9;font-weight:400}
    .step.cur{background:#000;color:#fff}
    .step.cur .n{color:var(--acc)}
    .step.cur p{color:#b2b2b7}
    .step h3{font-weight:600;font-size:1.1rem;letter-spacing:-.02em;margin-top:auto}
    .step p{font-size:.9rem;color:var(--mute);line-height:1.55}

    .duo{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .block{background:var(--card);border-radius:var(--r);padding:28px}
    .block p.txt{margin-top:12px;color:var(--mute);font-size:.95rem;line-height:1.65}
    .list{margin-top:20px;list-style:none}
    .list li{display:flex;gap:12px;align-items:center;padding:13px 0;border-top:1px solid var(--line);font-size:.92rem}
    .list li::before{content:"";width:8px;height:8px;border-radius:2px;background:var(--ink);flex:none}
    .ticket{margin-top:22px;border-radius:14px;background:var(--soft);padding:16px 18px}
    .ticket-top{display:flex;align-items:center;justify-content:space-between;gap:10px}
    .ticket-top b{font-weight:600;font-size:.92rem}
    .pill{display:inline-flex;align-items:center;border-radius:999px;padding:3px 10px;font-size:.72rem;font-weight:600}
    .pill-warn{background:var(--acc);color:#1a1500}
    .pill-dark{background:var(--ink);color:#fff}
    .ticket p{margin-top:6px;font-size:.9rem;color:var(--mute)}
    .ticket-foot{display:flex;align-items:center;gap:10px;margin-top:14px;font-size:.8rem;color:var(--mute)}
    .flow{display:flex;gap:6px;margin-top:16px}
    .flow i{flex:1;height:4px;border-radius:3px;background:#dcdcdc}
    .flow i.on{background:var(--ink)}

    .cta{background:#000;color:#fff;border-radius:28px;padding:44px;display:flex;flex-wrap:wrap;gap:24px;align-items:center;justify-content:space-between;position:relative;overflow:hidden}
    .cta::after{content:"";position:absolute;right:-60px;top:-80px;width:260px;height:260px;border-radius:50%;background:radial-gradient(circle,rgba(246,217,76,.35),transparent 70%)}
    .cta h2{max-width:640px;margin:0;position:relative;z-index:1}
    .cta .cta-row{margin:0;position:relative;z-index:1}
    .cta .btn-ghost{background:transparent;color:#fff;border-color:#3d3d41}
    .cta .btn-ghost:hover{background:#1b1b1d;border-color:#58585d}

    footer{padding:28px 0 36px;color:var(--mute);font-size:.8rem}
    footer .wrap{display:flex;flex-wrap:wrap;justify-content:space-between;gap:8px;border-top:1px solid #d9d9d9;padding-top:22px}

    @media (max-width:1100px){
      .hero{grid-template-columns:1fr}
      .stack{display:grid;grid-template-columns:repeat(2,1fr)}
    }
    @media (max-width:860px){
      .steps,.duo{grid-template-columns:1fr}
      .stage{grid-template-columns:1fr;padding-right:0}
      .rail{flex-direction:row;position:static;justify-self:center;order:2;margin-top:8px}
      .stage-main{order:1}
      .kpis{grid-template-columns:1fr;gap:18px}
      .kpi{justify-content:flex-start}
    }
    @media (max-width:620px){
      .wrap{padding:0 14px}
      .stack{grid-template-columns:1fr}
      .btn-hide{display:none}
      .block,.cta{padding:22px}
      .cta{border-radius:22px}
    }
    @media (prefers-reduced-motion:reduce){
      html{scroll-behavior:auto}
      *{animation:none!important;transition:none!important}
    }
  </style>
</head>
<body>

<div class="wrap">
  <header class="top">
    <a href="index.php" class="brand" aria-label="Urbahan home">
      <span class="mark"><img src="/tenant-system/public/assets/urbahan-logo.png" alt="" onerror="this.replaceWith(document.createTextNode('U.'))"></span>
      <span>Urbahan</span>
    </a>
    <nav class="nav" aria-label="Account">
      <a href="login.php" class="btn btn-ghost">Sign in</a>
      <a href="register.php" class="btn btn-dark">Create account</a>
    </nav>
  </header>

  <main>
    <!-- HERO -->
    <div class="hero" id="overview">
      <div class="stage">
        <nav class="rail" aria-label="Sections">
          <a href="#overview" class="on" aria-label="Overview" title="Overview"><svg viewBox="0 0 24 24"><circle cx="8" cy="8" r="3"/><circle cx="16" cy="8" r="3"/><circle cx="8" cy="16" r="3"/><circle cx="16" cy="16" r="3"/></svg></a>
          <a href="#rent-sheet" aria-label="Rent sheet" title="Rent sheet"><svg viewBox="0 0 24 24"><path d="M12 3v18M16.5 7.5c-.8-1.2-2.4-2-4.5-2-2.6 0-4 1.2-4 2.8 0 4 9 1.8 9 6 0 1.7-1.7 3-4.5 3-2.3 0-4-.9-5-2.3"/></svg></a>
          <a href="#repairs" aria-label="Repairs" title="Repairs"><svg viewBox="0 0 24 24"><path d="M14.7 6.3a4 4 0 0 0 5 5l-9.4 9.4a2.1 2.1 0 0 1-3-3l9.4-9.4a4 4 0 0 0-2-2z"/></svg></a>
          <a href="#steps" aria-label="Steps" title="Steps"><svg viewBox="0 0 24 24"><path d="M7 3h8l4 4v14H7z"/><path d="M15 3v4h4M10 12h6M10 16h6"/></svg></a>
          <a href="#get-started" aria-label="Get started" title="Get started"><svg viewBox="0 0 24 24"><path d="M5 20V10M12 20V4M19 20v-7"/></svg></a>
        </nav>

        <div class="stage-main">
          <p class="eyebrow">Rent &amp; repairs overview</p>
          <h1>Rent owed by month.<br><b>Repairs owed to a person.</b></h1>
          <p class="lede">
            Urbahan keeps the rent sheet for each property — every month a tenant lived there, what came in, what is still out —
            and moves a broken tap from the tenant's phone to the caretaker's own queue, with each step recorded.
          </p>
          <div class="cta-row">
            <a href="register.php" class="btn btn-dark btn-lg">Create your rent sheet
              <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
            </a>
            <a href="login.php" class="btn btn-ghost btn-lg">Sign in</a>
          </div>
          <p class="note">Signing up names your first property. Rooms and tenants come next.</p>

          <div class="scene" aria-hidden="true">
            <svg viewBox="0 0 560 360" xmlns="http://www.w3.org/2000/svg">
              <ellipse cx="280" cy="342" rx="262" ry="11" fill="rgba(0,0,0,.14)"/>
              <?= tower(70, 322, 100, 190, 3, 8) ?>
              <?= tower(380, 322, 90, 214, 3, 9) ?>
              <?= tower(208, 326, 118, 276, 4, 12, 26) ?>
              <?= tower(92, 338, 132, 104, 4, 4, 24) ?>
              <?= tower(296, 338, 120, 126, 4, 5, 24) ?>
              <?= tree(58, 338) ?>
              <?= tree(250, 340) ?>
              <?= tree(448, 338) ?>
              <?= tree(490, 336) ?>
            </svg>
          </div>

          <div class="kpis">
            <div class="kpi tnum"><strong><?= $rate ?>%</strong><span><em>Rent collected</em><?= $paidCells ?> of <?= $cells ?> months</span></div>
            <div class="kpi tnum"><strong><?= number_format($total) ?></strong><span><em>Outstanding</em><?= $tenants ?> tenants · UGX</span></div>
            <div class="kpi tnum"><strong>1</strong><span><em>Repair assigned</em>to a named person</span></div>
          </div>
        </div>
      </div>

      <aside class="stack" aria-label="Portfolio snapshot">
        <div class="card card-port">
          <h3>Outstanding rent</h3>
          <p class="big tnum"><?= number_format($total) ?> <small>UGX</small></p>
          <p class="sub">Kiwatule Block B · <?= $tenants ?> tenants</p>
        </div>

        <div class="card card-dark">
          <span class="dots" aria-hidden="true">···</span>
          <h3>Collection velocity</h3>
          <div class="vel">
            <p class="big tnum"><?= $rate ?>%</p>
            <div class="meta tnum">
              <span><b><?= $paidCells ?></b> Paid</span><span><b><?= $openCells ?></b> Open</span>
              <span><b><?= $cells ?></b> Total</span><span><b><?= count($months) ?></b> Months</span>
            </div>
          </div>
          <div class="ticks" aria-hidden="true">
            <?php for ($i = 0; $i < $tickCount; $i++):
                $cls = $i < $tickFill ? ($i >= $tickFill - 9 ? 'y' : 'f') : '';
            ?>
              <i class="<?= $cls ?>" style="animation-delay:<?= $i * 9 ?>ms"></i>
            <?php endfor; ?>
          </div>
        </div>

        <div class="card">
          <span class="dots" aria-hidden="true">···</span>
          <h3>Rents cleared</h3>
          <div class="sold">
            <p class="big tnum"><?= $paidCells ?></p>
            <div class="bars" aria-hidden="true">
              <?php foreach ($perMonth as $i => $n): ?>
                <i class="<?= $i === count($perMonth) - 1 ? 'y' : '' ?>" style="height:<?= max(12, (int) round($n / $maxMonth * 100)) ?>%;animation-delay:<?= $i * 70 ?>ms" title="<?= e($months[$i]) ?>: <?= $n ?>"></i>
              <?php endforeach; ?>
            </div>
          </div>
          <p class="sub">Tenants paid per month, <?= e($months[0]) ?> to <?= e(end($months)) ?></p>
        </div>

        <div class="card">
          <span class="dots" aria-hidden="true">···</span>
          <h3>Rent sheet coverage</h3>
          <div class="arcs" aria-hidden="true">
            <svg viewBox="0 0 300 150" fill="none" stroke="#0b0b0c" stroke-width="1.4">
              <path d="M10 140A140 140 0 0 1 290 140"/>
              <path d="M10 140A105 105 0 0 1 220 140"/>
              <path d="M10 140A72 72 0 0 1 154 140"/>
              <g fill="#0b0b0c" stroke="none"><circle cx="10" cy="140" r="3.5"/><circle cx="154" cy="140" r="3.5"/><circle cx="220" cy="140" r="3.5"/><circle cx="290" cy="140" r="3.5"/></g>
            </svg>
          </div>
          <div class="arcs-foot tnum">
            <span><?= $paidCells ?> Paid</span>
            <span class="pct"><?= $rate ?>%</span>
            <span><?= $openCells ?> Open</span>
          </div>
        </div>
      </aside>
    </div>

    <!-- RENT SHEET -->
    <section id="rent-sheet">
      <div class="sec-head">
        <div>
          <p class="kicker">Rent sheet</p>
          <h2>Who owes, and for how many months</h2>
        </div>
        <a href="register.php" class="btn btn-dark btn-hide">Start yours</a>
      </div>

      <div class="duo" style="grid-template-columns:minmax(0,1.5fr) minmax(0,1fr)">
        <div class="panel">
          <div class="panel-head">
            <div><p>Kiwatule Block B</p><p>6 months to August</p></div>
            <p>Rent sheet</p>
          </div>
          <div class="tablewrap">
            <table>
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
                    <td><span style="font-weight:500"><?= e($row['name']) ?></span><span class="rm"><?= e($row['room']) ?></span></td>
                    <?php foreach ($row['paid'] as $paid): ?>
                      <td>
                        <?php if ($paid): ?>
                          <span class="chip ok" title="Paid"><svg viewBox="0 0 24 24"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>
                        <?php else: ?>
                          <span class="chip" title="Open"></span>
                        <?php endif; ?>
                      </td>
                    <?php endforeach; ?>
                    <td style="<?= $row['balance'] > 0 ? '' : 'color:#b4b4b8;font-weight:400' ?>"><?= $row['balance'] > 0 ? number_format($row['balance']) : '—' ?></td>
                  </tr>
                <?php endforeach; ?>
              </tbody>
              <tfoot>
                <tr>
                  <td colspan="<?= count($months) + 1 ?>" class="lbl">Outstanding</td>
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
          <p class="kicker">How it is built</p>
          <p class="txt" style="margin-top:8px">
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
    </section>

    <!-- STEPS -->
    <section id="steps">
      <div class="sec-head">
        <div>
          <p class="kicker">Getting started</p>
          <h2>Three steps, in order</h2>
        </div>
      </div>
      <ol class="steps" style="list-style:none">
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
    </section>

    <!-- REPAIRS -->
    <section id="repairs">
      <div class="duo">
        <div class="block">
          <p class="kicker">Repairs</p>
          <h2 style="font-size:clamp(1.8rem,3vw,2.5rem)">A repair with a name on it</h2>
          <p class="txt">
            The tenant reports the fault with a photo. You hand it to a property manager or rent collector; it appears in their own queue,
            they move it forward, and the tenant is told each time.
          </p>
        </div>
        <div class="block" style="background:#000;color:#fff">
          <div class="ticket" style="background:#161617">
            <div class="ticket-top">
              <b>#18 · Plumbing · B04</b>
              <span class="pill pill-warn">Urgent</span>
            </div>
            <p style="color:#a8a8ad">Leaking elbow under the kitchen sink.</p>
            <div class="ticket-foot" style="color:#a8a8ad">
              <span class="pill" style="background:#fff;color:#000">Assigned</span>
              <span>Ssemakula P. · property manager</span>
            </div>
            <div class="flow" aria-hidden="true">
              <i class="on" style="background:#f6d94c"></i><i class="on" style="background:#f6d94c"></i><i style="background:#3a3a3d"></i><i style="background:#3a3a3d"></i>
            </div>
            <p style="font-size:.74rem;margin-top:10px;color:#8d8d92">Reported · Assigned · In progress · Resolved</p>
          </div>
        </div>
      </div>
    </section>

    <!-- CTA -->
    <section id="get-started" style="padding-bottom:12px">
      <div class="cta">
        <h2>Start with one property. Add the next when it fills up.</h2>
        <div class="cta-row">
          <a href="register.php" class="btn btn-acc btn-lg">Create account</a>
          <a href="login.php" class="btn btn-ghost btn-lg">Sign in</a>
        </div>
      </div>
    </section>
  </main>
</div>

<footer>
  <div class="wrap">
    <p>Urbahan · rent and maintenance for rental property</p>
    <p>Kampala, Uganda</p>
  </div>
</footer>
</body>
</html>