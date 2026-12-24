<?php // Faux DeepSeek pour les tests : aucune clé, aucun réseau, aucun coût.
usleep(300000);
$b = json_decode((string)file_get_contents('php://input'), true) ?: [];
if (($log = getenv('FAKE_LOG')) !== false) { file_put_contents($log, (string)($b['messages'][0]['content'] ?? '') . "\n--THINKING " . json_encode($b['thinking'] ?? null) . ' MAXTOK ' . ($b['max_tokens'] ?? '') . "\n", FILE_APPEND); }
$pr = (string)($b['messages'][0]['content'] ?? '');
if (str_contains($pr, '[[ECHEC]]')) { http_response_code(500); echo '{"error":{"message":"panne simulée"}}'; exit; }
// [[VIDE]] : comme le vrai DeepSeek, contenu vide tant que le raisonnement mange le budget (max_tokens < 6000).
if (str_contains($pr, '[[VIDE]]') && (int)($b['max_tokens'] ?? 0) < 6000) { header('Content-Type: application/json'); echo json_encode(['choices' => [['message' => ['content' => '', 'reasoning_content' => 'réflexion...'], 'finish_reason' => 'length']], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 3500]]); exit; }
$c = ['etapes' => [['tache' => 'Repérer', 'heures' => 1], ['tache' => 'Poser <b>x</b>', 'heures' => 2.5]], 'hypotheses' => ['H1'],
  'materiel' => [['designation' => 'Boîtier', 'qte' => 4, 'unite' => 'pièce']], 'consommables' => [['designation' => 'Serre-câbles', 'qte' => 20, 'unite' => 'pièce']],
  'outillage_specifique' => [], 'cables' => [['usage' => 'poteaux', 'longueur_m' => 70, 'puissance_w' => 1500]], 'electrique' => !str_contains($pr, 'Prestation : « Reprise infiltration'), 'questions' => [['question' => 'Q1', 'choix' => ['Oui', 'Non']], 'Q2 ancienne'], 'reserves' => ['R1']];
// Demande de l'appli Android : un prix, un lien et un doublon glissés exprès dans la réponse.
if (str_contains($pr, 'préparer ses achats')) { $c = ['materiel' => [['designation' => 'Peinture mate blanche (environ 45,90 € TTC)', 'qte' => 12, 'unite' => 'L', 'prix' => 45.9], ['designation' => 'Sous-couche https://exemple.fr/p?id=1', 'qte' => 6, 'unite' => 'L'], ['designation' => 'sous-couche', 'qte' => 1], 'texte seul'], 'fournitures' => [['designation' => 'Adhésif de masquage', 'qte' => 'x', 'unite' => 'rouleau']], 'hypotheses' => ['Surface supposée de 40 m²']]; }
header('Content-Type: application/json');
echo json_encode(['choices' => [['message' => ['content' => json_encode($c)]]], 'usage' => ['prompt_tokens' => 300, 'completion_tokens' => 200], 'data' => []]);
