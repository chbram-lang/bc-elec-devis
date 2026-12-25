<?php // Faux DeepSeek pour les tests : aucune clé, aucun réseau, aucun coût.
usleep(300000);
$b = json_decode((string)file_get_contents('php://input'), true) ?: [];
if (($log = getenv('FAKE_LOG')) !== false) { file_put_contents($log, (string)($b['messages'][0]['content'] ?? '') . "\n--THINKING " . json_encode($b['thinking'] ?? null) . ' MAXTOK ' . ($b['max_tokens'] ?? '') . "\n", FILE_APPEND); }
// Recherche web : pages fictives. La première affiche un prix public TTC, la deuxième un prix HT, la troisième aucun prix.
if (str_ends_with((string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH), '/v1/tools/search')) {
    if (str_contains((string)($b['query'] ?? ''), 'PANNE')) { http_response_code(402); echo '{"error":{"message":"solde"}}'; exit; }
    header('Content-Type: application/json'); $p = static fn($t, $u, $c) => ['title' => $t, 'url' => $u, 'content' => $c, 'summary' => '', 'snippet' => '', 'rerank_score' => 2];
    echo json_encode(['type' => 'text', 'results' => str_contains((string)$b['query'], 'introuvable') ? [] : [$p('PAC ESSAI-HW140X', 'https://www.exemple-a.fr/pac', "Réf. ESSAI-HW140X Prix public 12\u{202F}639,30 € TTC dont 23,70 € d'éco-participation"),
        $p('PAC 14 kW', 'https://exemple-b.fr/p', 'Couronne ou pompe 14 kW, lot de 25 : 1 000,00 € HT'), $p('Sans prix', 'https://exemple-c.fr/', 'Demandez un devis'), $p('Piège', 'javascript:alert(1)', '10 €')]]); exit;
}
$pr = (string)($b['messages'][0]['content'] ?? '');
if (str_contains($pr, '[[ECHEC]]')) { http_response_code(500); echo '{"error":{"message":"panne simulée"}}'; exit; }
// [[VIDE]] : comme le vrai DeepSeek, contenu vide tant que le raisonnement mange le budget (max_tokens < 6000).
if (str_contains($pr, '[[VIDE]]') && (int)($b['max_tokens'] ?? 0) < 6000) { header('Content-Type: application/json'); echo json_encode(['choices' => [['message' => ['content' => '', 'reasoning_content' => 'réflexion...'], 'finish_reason' => 'length']], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 3500]]); exit; }
$c = ['etapes' => [['tache' => 'Repérer', 'heures' => 1], ['tache' => 'Poser <b>x</b>', 'heures' => 2.5]], 'hypotheses' => ['H1'],
  'materiel' => [['designation' => 'Boîtier', 'qte' => 4, 'unite' => 'pièce']], 'consommables' => [['designation' => 'Serre-câbles', 'qte' => 20, 'unite' => 'pièce']],
  'outillage_specifique' => [], 'cables' => [['usage' => 'poteaux', 'longueur_m' => 70, 'puissance_w' => 1500]], 'electrique' => !str_contains($pr, 'Prestation : « Reprise infiltration'), 'questions' => [['question' => 'Q1', 'choix' => ['Oui', 'Non']], 'Q2 ancienne'], 'reserves' => ['R1']];
// Demande de l'appli Android : un prix, un lien et un doublon glissés exprès dans la réponse.
if (str_contains($pr, 'préparer ses achats')) { $c = ['materiel' => [['designation' => 'Peinture mate blanche (environ 45,90 € TTC)', 'qte' => 12, 'unite' => 'L', 'prix' => 45.9], ['designation' => 'Sous-couche https://exemple.fr/p?id=1', 'qte' => 6, 'unite' => 'L'], ['designation' => 'sous-couche', 'qte' => 1], 'texte seul'], 'fournitures' => [['designation' => 'Adhésif de masquage', 'qte' => 'x', 'unite' => 'rouleau']], 'hypotheses' => ['Surface supposée de 40 m²'], 'comprend' => 'Cette prestation comprend la peinture des murs.']; }
// Tarifs : la troisième offre est inventée (montant absent de la page), la quatrième vise une page qui n'existe pas.
if (str_contains($pr, 'tarifs publics')) { $c = ['offres' => [['page' => 1, 'article' => 'Lot', 'prix' => 1000, 'taxe' => 'HT', 'contenance' => 25, 'exact' => true], ['page' => 0, 'article' => 'PAC', 'prix' => 12639.3, 'taxe' => 'TTC', 'contenance' => 1, 'exact' => true], ['page' => 0, 'prix' => 99.9], ['page' => 7, 'prix' => 10]]]; }
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode($c)]]], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 200], 'data' => []]);
