<?php
declare(strict_types=1);
// Appels à l'IA (DeepSeek, format OpenAI). La clé reste côté serveur. L'IA propose, le code calcule les prix.
const DV_PII = '/[\w.+-]+@[\w-]+\.[\w.]+|\b0[1-9]([ .]?\d{2}){4}\b|\bIBAN\b|\bFR\d{2}\s?\d{4}/i';

function dv_consigne(string $presta, float $taux = 0.0, string $ctx = ''): string {
    $c = $ctx !== '' ? "Contexte du chantier (donné par l'artisan) : $ctx\n" : '';
    return "Tu aides un artisan auto-entrepreneur du bâtiment (électricien, domotique ; il intervient aussi, plus rarement, sur d'autres petits travaux), qui travaille seul, à préparer le chiffrage d'un devis. Prestation : « $presta ».\n" . $c
      . "Réponds UNIQUEMENT par un objet JSON : {\"etapes\": [{\"tache\": texte, \"heures\": nombre}], \"hypotheses\": [texte], \"materiel\": [{\"designation\": texte, \"qte\": nombre, \"unite\": texte}], \"consommables\": [{\"designation\": texte, \"qte\": nombre, \"unite\": texte}], \"outillage_specifique\": [texte], \"cables\": [{\"usage\": texte, \"longueur_m\": nombre, \"puissance_w\": nombre}], \"electrique\": booléen, \"questions\": [{\"question\": texte, \"choix\": [texte]}], \"reserves\": [texte]}.\n"
      . "Règles. 1) Périmètre minimal : ne chiffre que ce qui est écrit dans la prestation ou dans le contexte. Tout le reste est exclu : mets-le en réserve ou pose une question (tranchée, saignées, rebouchage, peinture, plomberie, maçonnerie...). "
      . "2) etapes : les tâches de l'artisan, en heures, avec la durée MOYENNE constatée sur chantier (ni optimiste, ni prudente). Une étape par tâche réelle, sans doublon, sans temps de trajet. Le code additionne les heures. "
      . "3) materiel : matériel qui reste posé chez le client. consommables : petites fournitures (gel, serre-câbles, vis, ruban...). outillage_specifique : seulement un outil inhabituel à louer ou à acheter pour cette prestation, sinon une liste vide. L'électricien possède l'outillage courant et les appareils de mesure (isolement, terre, pince ampèremétrique) : ne les liste jamais. Ne mets jamais le même article dans deux listes. "
      . "4) Quantités réalistes avec 10 % de marge, nombres entiers pour les pièces. Aucun prix, aucune référence commerciale. "
      . "5) cables : pour chaque câble neuf, l'usage, la longueur en mètres et la puissance maximale en watts. Ne donne PAS la section : le code la calcule. Liste vide s'il n'y a pas de câble neuf. "
      . "6) Si une information manque, pose une hypothèse prudente et note-la dans hypotheses. 4 questions maximum, les plus utiles, jamais une question dont la réponse est déjà dans la prestation ou le contexte. Chaque question propose 2 à 5 réponses possibles courtes dans choix (le client en choisit une ; le code ajoute lui-même « Autre »). Si aucune liste n'a de sens (valeur à mesurer), mets choix à []. 7) electrique : true seulement si la prestation touche à l'installation électrique (prises, éclairage, tableau, câblage, borne, domotique...), false sinon (infiltration, plomberie, maçonnerie, peinture...). Si electrique est false, tu ne mentionnes l'électricité nulle part, ni dans les questions, ni dans les réserves, ni dans le matériel, sauf si la prestation le demande. 8) 4 réserves maximum, courtes, précises, propres au domaine de cette prestation (par exemple pour une infiltration : origine de la fuite non recherchée, réparation de la cause non comprise, reprise des peintures exclue). Jamais une réserve hors sujet. Français correct, phrases courtes.";
}

function dv_ia_body(array $cfg, string $prompt, bool $think, int $maxTokens): array {
    return ['model' => (string)($cfg['model'] ?? 'deepseek-flash'), 'messages' => [['role' => 'user', 'content' => $prompt]], 'stream' => false,
            'max_tokens' => $maxTokens, 'response_format' => ['type' => 'json_object'], 'thinking' => ['type' => $think ? 'enabled' : 'disabled']];
}

// Lit la réponse brute de l'API. Retourne data (objet JSON utile ou null), vide (rien d'exploitable), tronque, tin, tout.
function dv_ia_extract(string $raw): array {
    $out = ['data' => null, 'vide' => false, 'tronque' => false, 'tin' => 0, 'tout' => 0, 'err' => ''];
    $j = json_decode($raw, true);
    if (!is_array($j)) { $out['err'] = 'Réponse illisible'; $out['vide'] = true; return $out; }
    if (isset($j['error'])) { $out['err'] = is_array($j['error']) ? (string)($j['error']['message'] ?? 'Erreur de l’API') : (string)$j['error']; return $out; }
    $out['tin'] = (int)($j['usage']['prompt_tokens'] ?? 0); $out['tout'] = (int)($j['usage']['completion_tokens'] ?? 0);
    $m = $j['choices'][0]['message'] ?? []; $out['tronque'] = (($j['choices'][0]['finish_reason'] ?? '') === 'length');
    $parse = static function (string $s): ?array {
        $s = trim($s); if ($s === '') { return null; }
        $a = json_decode($s, true); if (is_array($a)) { return $a; }
        $i = strpos($s, '{'); $k = strrpos($s, '}');
        if ($i !== false && $k !== false && $k > $i) { $a = json_decode(substr($s, $i, $k - $i + 1), true); if (is_array($a)) { return $a; } }
        return null;
    };
    $d = $parse((string)($m['content'] ?? ''));
    // Contenu vide mais réflexion présente : on ne retient que ce qui ressemble à notre objet.
    if ($d === null && trim((string)($m['content'] ?? '')) === '') { $r = $parse((string)($m['reasoning_content'] ?? '')); if ($r !== null && array_key_exists('etapes', $r)) { $d = $r; } }
    $out['data'] = $d;
    if ($d === null) { $out['vide'] = true; $out['err'] = $out['tronque'] ? 'Réponse coupée (trop longue)' : 'Réponse vide ou sans JSON exploitable'; }
    return $out;
}

// Lance les appels en parallèle ; ceux qui reviennent vides ou coupés sont relancés une fois, raisonnement coupé et plus de place.
// Retour : ['items' => une entrée par prompt (data, code, curl, err, raw, retry, tin, tout), 'tin' => total, 'tout' => total].
function dv_ia_run(array $cfg, array $prompts, bool $think = false): array {
    $tin = 0; $tout = 0;
    $passe = static function (array $cfg, array $ps, bool $think, int $max): array {
        $mh = curl_multi_init(); $hs = [];
        foreach ($ps as $k => $pr) {
            $ch = curl_init(rtrim((string)($cfg['base'] ?? 'https://api.deepseek.com'), '/') . '/chat/completions');
            curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 150, CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . (string)($cfg['api_key'] ?? '')],
                CURLOPT_POSTFIELDS => json_encode(dv_ia_body($cfg, $pr, $think, $max), JSON_UNESCAPED_UNICODE)]);
            curl_multi_add_handle($mh, $ch); $hs[$k] = $ch;
        }
        do { $r = curl_multi_exec($mh, $run); if ($run) { curl_multi_select($mh, 1.0); } } while ($run && $r === CURLM_OK);
        $o = [];
        foreach ($hs as $k => $ch) {
            $raw = (string)curl_multi_getcontent($ch); $x = dv_ia_extract($raw);
            $x['code'] = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $x['curl'] = curl_error($ch); $x['raw'] = substr($raw, 0, 300); $x['retry'] = false;
            curl_multi_remove_handle($mh, $ch); curl_close($ch); $o[$k] = $x;
        }
        curl_multi_close($mh);
        return $o;
    };
    $res = $passe($cfg, $prompts, $think, $think ? 9000 : 3500);
    $again = [];
    foreach ($res as $k => $x) { $tin += $x['tin']; $tout += $x['tout']; if ($x['data'] === null && ($x['vide'] || $x['tronque']) && $x['code'] < 500) { $again[$k] = $prompts[$k]; } }
    if ($again) {
        foreach ($passe($cfg, $again, false, 8000) as $k => $x) { $x['retry'] = true; $tin += $x['tin']; $tout += $x['tout']; $res[$k] = $x; }
    }
    return ['items' => $res, 'tin' => $tin, 'tout' => $tout];
}
