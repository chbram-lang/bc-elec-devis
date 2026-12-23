<?php
declare(strict_types=1);
function adm_head(string $title): void { ?>
<!DOCTYPE html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow"><title><?= e($title) ?> – Gestion BC Elec</title>
<style>
:root{color-scheme:light dark;--bg:#f6f5f0;--s:#fff;--ink:#1c262b;--mu:#53616a;--ln:#d9d8d0;--sg:#f2c230;--al:#b3261e}
@media (prefers-color-scheme:dark){:root{--bg:#12191d;--s:#1b252a;--ink:#f1f0ea;--mu:#a7b3ba;--ln:#2f3b42;--al:#ff8a80}}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:16px/1.5 system-ui,-apple-system,"Segoe UI",sans-serif}
.w{max-width:60rem;margin:0 auto;padding:1rem}
h1{font-size:1.5rem;margin:.2rem 0 1rem}a{color:inherit}
.top{display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap;margin-bottom:1rem}
.card{overflow-wrap:anywhere;min-width:0;background:var(--s);border:1px solid var(--ln);border-radius:.5rem;padding:1rem;margin-bottom:.8rem}
.card.new{border-left:.4rem solid var(--sg)}
.row{display:flex;gap:.6rem;flex-wrap:wrap;align-items:center}.sp{justify-content:space-between}
.mu{color:var(--mu);font-size:.92rem}.badge{display:inline-block;padding:.1rem .6rem;border-radius:2rem;border:1px solid var(--ln);font-size:.85rem}
.badge.n{background:var(--sg);color:#1c262b;border-color:var(--sg);font-weight:700}.badge.u{background:var(--al);color:#fff;border-color:var(--al);font-weight:700}
input,select{padding:.6rem;border:2px solid var(--ln);border-radius:.4rem;background:var(--s);color:var(--ink);font:inherit;width:100%;max-width:26rem}
button,.btn{display:inline-block;padding:.6rem 1rem;border-radius:.4rem;border:2px solid var(--sg);background:var(--sg);color:#1c262b;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
button.g,.btn.g{background:transparent;color:var(--ink);border-color:var(--ln)}button.d{background:transparent;color:var(--al);border-color:var(--al)}
.msg{white-space:pre-wrap;overflow-wrap:anywhere;word-break:break-word;max-width:100%;background:var(--bg);border-radius:.4rem;padding:.8rem;margin:.6rem 0}
.ph{display:grid;grid-template-columns:repeat(auto-fill,minmax(11rem,1fr));gap:.6rem;margin-top:.6rem}.ph img{width:100%;height:11rem;object-fit:cover;border-radius:.4rem;border:1px solid var(--ln);display:block}
.err{color:var(--al);font-weight:700}.ok{font-weight:700}

.kpis{display:grid;grid-template-columns:repeat(auto-fit,minmax(9.5rem,1fr));gap:.6rem;margin-bottom:1rem}
.kpi{background:var(--s);border:1px solid var(--ln);border-radius:.5rem;padding:.7rem .9rem}.kpi b{display:block;font-size:1.5rem;line-height:1.2}.kpi span{font-size:.85rem;color:var(--mu)}
.kpi.hl{background:var(--sg);border-color:var(--sg);color:#1c262b}.kpi.hl span{color:#1c262b}
table.t{width:100%;border-collapse:collapse}table.t th,table.t td{padding:.4rem;border-bottom:1px solid var(--ln);text-align:left;vertical-align:top}table.t td.r,table.t th.r{text-align:right}
textarea{padding:.6rem;border:2px solid var(--ln);border-radius:.4rem;background:var(--s);color:var(--ink);font:inherit;width:100%;max-width:40rem}
label.f{display:block;margin:.5rem 0 .1rem;font-weight:600;font-size:.92rem}
.tl{list-style:none;padding:0;margin:.5rem 0}.tl li{padding:.2rem 0 .2rem 1.6rem;position:relative}.tl li:before{content:"";position:absolute;left:0;top:.5rem;width:.9rem;height:.9rem;border-radius:50%;border:2px solid var(--ln);background:var(--s)}
.tl li.done:before{background:#2e9e63;border-color:#2e9e63}.tl li.cur:before{background:var(--sg);border-color:var(--sg);box-shadow:0 0 0 .25rem rgba(242,194,48,.3)}
.bar{display:flex;gap:.4rem;flex-wrap:wrap;margin:.2rem 0 1rem}
</style></head><body><div class="w">
<?php }
function adm_nav(string $cur = ''): void {
    $items = ['tableau' => ['Tableau de bord', 'tableau.php'], 'demandes' => ['Demandes', ''], 'devis' => ['Devis', 'devis.php'], 'devisia' => ['Devis IA', 'devis-app/'], 'irve' => ['Fiche IRVE', 'irve.php'], 'chantiers' => ['Chantiers', 'chantiers.php'], 'abaques' => ['Tarifs', 'abaques.php'], 'simulateur' => ['Simulateur', 'simulateur.php'], 'stats' => ['Visites', 'stats.php'], 'securite' => ['Sécurité', 'securite.php']];
    echo '<p class="bar">';
    foreach ($items as $k => [$l, $u]) { echo '<a class="btn' . ($k === $cur ? '' : ' g') . '" href="/gestion-bc/' . $u . '">' . e($l) . '</a>'; }
    echo '</p>';
}
function adm_foot(): void { echo '</div></body></html>'; }
