#!/usr/bin/env php
<?php
/**
 * SMS Vert Pro — Serveur MCP (Model Context Protocol)
 *
 * Permet aux agents IA (Claude, GPT, LangChain, CrewAI, etc.)
 * d'envoyer des SMS via l'API SMS Vert Pro V2.
 *
 * Prérequis :
 *   1. Créez un compte gratuit sur https://www.smsvertpro.com
 *   2. Générez votre token API Bearer depuis l'API V2
 *   3. Définissez la variable d'environnement SMSVERTPRO_API_TOKEN
 *
 * Usage :
 *   SMSVERTPRO_API_TOKEN=votre_token php server.php
 *
 * @link https://www.smsvertpro.com/api-smsvertpro/
 * @link https://www.smsvertpro.com/integration-ia/
 */

// ─── Configuration ───────────────────────────────────────────────

define('API_URL',     'https://www.smsvertpro.com/api/v2/');
define('SERVER_NAME', 'smsvertpro');
define('SERVER_VERSION', '1.1.0');

$apiToken = getenv('SMSVERTPRO_API_TOKEN');
if(empty($apiToken))
{
    fwrite(STDERR, "[ERREUR] Variable d'environnement SMSVERTPRO_API_TOKEN non définie.\n");
    fwrite(STDERR, "Créez un compte sur https://www.smsvertpro.com puis générez votre token API.\n");
    exit(1);
}

// ─── Tools Definition ────────────────────────────────────────────

$tools = array(
    array(
        'name' => 'send_sms',
        'description' => "Envoie un SMS à un ou plusieurs destinataires via SMS Vert Pro. Les numéros doivent être au format international sans le '+' (ex: 33612345678 pour un numéro français). Un SMS fait 160 caractères ; au-delà, le message part en plusieurs SMS de 153 caractères, chacun facturé (count_sms_parts donne le nombre exact). Avant un envoi à plus de 10 numéros, montrer à l'utilisateur le texte, le nombre de destinataires et le coût, puis attendre son accord. IMPORTANT : un SMS commercial doit porter la mention 'STOP 36173' à la fin du message (obligation légale) ; sur la route marketing, elle est ajoutée si elle manque, mieux vaut l'écrire pour compter juste.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'to' => array(
                    'type' => 'array',
                    'items' => array('type' => 'string'),
                    'description' => "Liste des numéros destinataires au format international (ex: ['33612345678'])"
                ),
                'message' => array(
                    'type' => 'string',
                    'description' => 'Le contenu du SMS à envoyer'
                ),
                'sender' => array(
                    'type' => 'string',
                    'description' => "Nom de l'expéditeur affiché (11 car. max, alphanumérique). Ex: 'MaSociete'"
                ),
                'delay' => array(
                    'type' => 'string',
                    'description' => "Envoi différé (optionnel). Format: 'YYYY-MM-DD HH:MM'. Ex: '2026-04-15 09:00'"
                ),
                'cancellable' => array(
                    'type' => 'boolean',
                    'description' => "Avec delay seulement (optionnel, false par défaut) : garde l'envoi chez SMS Vert Pro jusqu'à l'heure prévue pour pouvoir l'annuler avec cancel_sms. À réserver aux envois de quelques numéros. Sans cette option, un envoi programmé est transmis tout de suite à l'opérateur et ne peut plus être annulé."
                )
            ),
            'required' => array('to', 'message', 'sender')
        )
    ),
    array(
        'name' => 'check_credits',
        'description' => "Consulte le solde de crédits SMS restants sur le compte SMS Vert Pro. 1 crédit = 1 SMS de 160 caractères.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => new \stdClass(),
            'required' => array()
        )
    ),
    array(
        'name' => 'get_delivery_report',
        'description' => "Récupère le rapport de délivrabilité d'une campagne SMS envoyée. Permet de vérifier si les SMS ont été délivrés, sont en attente ou en erreur.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'campaign_id' => array(
                    'type' => 'string',
                    'description' => "L'identifiant de la campagne retourné lors de l'envoi"
                )
            ),
            'required' => array('campaign_id')
        )
    ),
    array(
        'name' => 'get_responses',
        'description' => "Récupère les réponses SMS reçues pour une campagne donnée (SMS bidirectionnel). Utile pour les enquêtes, confirmations ou échanges avec les destinataires.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'campaign_id' => array(
                    'type' => 'string',
                    'description' => "L'identifiant de la campagne"
                )
            ),
            'required' => array('campaign_id')
        )
    ),
    array(
        'name' => 'verify_number',
        'description' => "Vérifie le format des numéros de téléphone d'une liste de contacts (syntaxe, longueur, indicatif). Ne vérifie pas si le numéro est actif, uniquement si le format est correct.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'list_id' => array(
                    'type' => 'string',
                    'description' => "L'identifiant de la liste de contacts à vérifier"
                )
            ),
            'required' => array('list_id')
        )
    ),
    array(
        'name' => 'get_blacklist',
        'description' => "Récupère la liste des numéros ayant envoyé STOP (liste noire / désabonnements). Ces numéros ne recevront plus de SMS marketing.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => new \stdClass(),
            'required' => array()
        )
    ),
    array(
        'name' => 'cancel_sms',
        'description' => "Annule un envoi programmé qui n'est pas encore parti, et recrédite le compte. Seuls les envois programmés avec cancellable=true (send_sms) ou avec delay_cancel par l'API sont annulables ; un envoi programmé sans cette option est déjà chez l'opérateur (réponse ALREADY_SENT ou INVALID_SMS). IMPORTANT : le campaign_id est TOUJOURS requis (retourné par send_sms). Pour annuler un SMS précis, fournir aussi le sms_id en plus du campaign_id.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'campaign_id' => array(
                    'type' => 'string',
                    'description' => "L'identifiant de la campagne à annuler"
                ),
                'sms_id' => array(
                    'type' => 'string',
                    'description' => "Optionnel. L'identifiant d'un SMS spécifique à annuler. Si non fourni, toute la campagne est annulée."
                )
            ),
            'required' => array('campaign_id')
        )
    ),
    array(
        'name' => 'generate_otp',
        'description' => "Génère un code à 6 chiffres et l'envoie par SMS pour l'authentification à deux facteurs. Le code est valable 5 minutes ; un seul code en cours par numéro (sinon OTP_ALREADY_EXIST). L'envoi est décompté comme un SMS. Étape suivante : demander le code reçu à l'utilisateur, puis appeler verify_otp avec le même numéro.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'to' => array(
                    'type' => 'string',
                    'description' => "Numéro du destinataire au format international (ex: '33612345678')"
                ),
                'sender' => array(
                    'type' => 'string',
                    'description' => "Nom de l'expéditeur"
                )
            ),
            'required' => array('to', 'sender')
        )
    ),
    array(
        'name' => 'verify_otp',
        'description' => "Vérifie le code OTP saisi par l'utilisateur. Résultats : OTP_TRUE (code bon, l'utilisateur est authentifié), OTP_FALSE (code faux ou expiré, avec le nombre d'essais restants), OTP_VERIFIED (code déjà validé auparavant : ne pas l'accepter une seconde fois). Le code est annulé après 5 essais faux ; rappeler alors generate_otp. Ne consomme aucun crédit.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'to' => array(
                    'type' => 'string',
                    'description' => "Numéro du destinataire utilisé lors de la génération"
                ),
                'code' => array(
                    'type' => 'string',
                    'description' => "Le code OTP saisi par l'utilisateur"
                )
            ),
            'required' => array('to', 'code')
        )
    ),
    array(
        'name' => 'count_sms_parts',
        'description' => "Calcule localement combien de SMS (parts) un message va consommer, sur le texte tel que l'API l'enverra. N'envoie rien, ne consomme aucun crédit. 1 SMS = 160 caractères (153 par partie au-delà) ; { } [ ] | \\ comptent double. Les caractères hors alphabet SMS sont convertis à l'envoi (â ê î ô û ç ë ï perdent leur accent, € devient E, œ devient oe) : le texte converti est renvoyé. Seuls les émojis sont refusés (EMOJI_NOT_ALLOWED), sauf option activée sur demande auprès du support.",
        'inputSchema' => array(
            'type' => 'object',
            'properties' => array(
                'message' => array(
                    'type' => 'string',
                    'description' => "Texte du SMS à analyser"
                )
            ),
            'required' => array('message')
        )
    )
);

// ─── Texte et comptage comme l'API SMS Vert Pro V2 ──────────────
// L'API convertit les caractères hors alphabet SMS avant l'envoi (accents, €, œ,
// ponctuation typographique) et ne refuse que les émojis. Ces fonctions reprennent
// sa conversion et son comptage pour annoncer le nombre exact de SMS facturés.

function smsvpContientEmoji($texte) {
    return preg_match('/(?:[\x{1F600}-\x{1F64F}]|[\x{1F300}-\x{1F5FF}]|[\x{1F680}-\x{1F6FF}]|[\x{1F700}-\x{1F77F}]|[\x{1F780}-\x{1F7FF}]|[\x{2600}-\x{26FF}]|[\x{2700}-\x{27BF}]|[\x{1F900}-\x{1F9FF}]|[\x{1FA70}-\x{1FAFF}]|[\x{1F1E6}-\x{1F1FF}])/u', $texte) === 1;
}

function smsvpTexteEnvoye($texte) {
    $texte = strtr((string)$texte, array(
        "\xE2\x80\x98" => "'",  "\xE2\x80\x99" => "'",  "\xE2\x80\x9A" => "'",  "\xE2\x80\x9B" => "'",
        "\xE2\x80\x9C" => '"',  "\xE2\x80\x9D" => '"',  "\xE2\x80\x9E" => '"',  "\xE2\x80\x9F" => '"',
        "\xE2\x80\x93" => '-',  "\xE2\x80\x94" => '-',  "\xE2\x80\x95" => '-',
        "\xE2\x80\xA6" => '...',
        "\xC2\xA0"     => ' ',
    ));
    $texte = strtr($texte, array(
        'Â'=>'A','Ã'=>'A','Å'=>'A','Ç'=>'C','Ê'=>'E','Ë'=>'E','Ì'=>'I','Í'=>'I','Î'=>'I','Ï'=>'I',
        'Ò'=>'O','Ó'=>'O','Ô'=>'O','Õ'=>'O','Ù'=>'U','Ú'=>'U','Û'=>'U','Ý'=>'Y',
        'â'=>'a','ã'=>'a','ç'=>'c','ê'=>'e','ë'=>'e','ì'=>'i','í'=>'i','î'=>'i','ï'=>'i',
        'ð'=>'o','ò'=>'o','ó'=>'o','ô'=>'o','õ'=>'o','ù'=>'u','ú'=>'u','û'=>'u','ý'=>'y','ÿ'=>'y',
        '€'=>'E','¨'=>' ','^'=>' ','~'=>' ','œ'=>'oe','Œ'=>'OE',
    ));
    $alphabet = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà\f{}\\[]|";
    $resultat = preg_replace_callback('/./us', function($m) use ($alphabet) {
        if(mb_strpos($alphabet, $m[0], 0, 'UTF-8') !== false) return $m[0];
        $translit = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $m[0]);
        if($translit === false || $translit === '?') return '';
        return preg_replace('/[\'`~^"]/', '', $translit);
    }, $texte);
    return $resultat === null ? $texte : $resultat;
}

// Positions d'un texte déjà converti : { } [ ] | \ comptent 2 et ne se coupent jamais entre deux parties
function smsvpPositions($texte) {
    $positions = array();
    foreach(preg_split('//u', str_replace(array("\r\n", "\r"), "\n", (string)$texte), -1, PREG_SPLIT_NO_EMPTY) as $c) {
        $positions[] = preg_match('/^[{}\\\\\[\]|]$/u', $c) ? 2 : 1;
    }
    return $positions;
}

function smsvpNbSms($texte) {
    $positions = smsvpPositions($texte);
    $total = array_sum($positions);
    if($total == 0) return 0;
    if($total <= 160) return 1;
    $parties = 1; $partie = 0;
    foreach($positions as $p) {
        if($partie + $p > 153) { $parties++; $partie = 0; }
        $partie += $p;
    }
    return $parties;
}

// ─── API Helper ──────────────────────────────────────────────────

function callApi($token, $payload)
{
    $endpoint = '';
    if(isset($payload['request']))
    {
        $endpoint = $payload['request'];
        unset($payload['request']);
    }
    $url = rtrim(API_URL, '/') . '/' . $endpoint;

    $ch = curl_init();
    curl_setopt_array($ch, array(
        CURLOPT_URL            => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode((object)$payload),
        CURLOPT_HTTPHEADER     => array(
            'Content-Type: application/json',
            'Authorization: Bearer ' . $token
        )
    ));
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err      = curl_error($ch);
    curl_close($ch);

    if($response === false)
    {
        return array('status' => 'CURL_ERROR', 'error' => $err);
    }

    $json = json_decode($response, true);
    return $json ?: array('status' => 'PARSE_ERROR', 'raw' => substr($response, 0, 500));
}

// ─── Tool Handlers ───────────────────────────────────────────────

function handleTool($toolName, $args, $token)
{
    switch($toolName)
    {
        case 'send_sms':
            $payload = array(
                'request' => 'send_sms',
                'message' => array(
                    'sender' => $args['sender'],
                    'text'   => $args['message']
                ),
                'recipients' => $args['to']
            );
            if(!empty($args['delay']))
            {
                $payload['message']['delay'] = $args['delay'];
                if(!empty($args['cancellable'])) { $payload['message']['delay_cancel'] = true; }
            }
            $result = callApi($token, $payload);
            if(isset($result['status']) && $result['status'] === 'SEND_OK')
            {
                return "SMS envoyé avec succès.\nCampagne ID : " . ($result['id'] ?? '?')
                     . "\nCrédits restants : " . ($result['credits'] ?? '?')
                     . "\nNombre de SMS : " . ($result['nbsms'] ?? '?')
                     . "\nDate : " . ($result['date'] ?? '?');
            }
            return "Erreur d'envoi : " . ($result['status'] ?? 'Inconnu') . "\n" . json_encode($result);

        case 'check_credits':
            $result = callApi($token, array('request' => 'credits'));
            if(isset($result['credits']))
            {
                return "Solde : " . $result['credits'] . " crédits SMS disponibles.";
            }
            return "Erreur : " . json_encode($result);

        case 'get_delivery_report':
            $result = callApi($token, array(
                'request'     => 'reports',
                'campaign_id' => $args['campaign_id']
            ));
            return json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        case 'get_responses':
            $result = callApi($token, array(
                'request'     => 'responses',
                'campaign_id' => $args['campaign_id']
            ));
            return json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        case 'verify_number':
            $result = callApi($token, array(
                'request'  => 'verify_numbers',
                'liste_id' => $args['list_id'],
                'action'   => 'check'
            ));
            return json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        case 'get_blacklist':
            $result = callApi($token, array('request' => 'blacklist'));
            return json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

        case 'cancel_sms':
            $payload = array(
                'request'     => 'cancel',
                'campaign_id' => $args['campaign_id']
            );
            if(!empty($args['sms_id']))
            {
                $payload['sms_id'] = $args['sms_id'];
            }
            $result = callApi($token, $payload);
            if(isset($result['status']) && $result['status'] === 'CANCEL_OK')
            {
                return "Annulation réussie.\nCrédits recrédités. Nouveau solde : " . ($result['credits'] ?? '?') . " crédits.";
            }
            if(isset($result['status']) && $result['status'] === 'INVALID_SMS')
            {
                return "Erreur : SMS introuvable ou déjà envoyé.";
            }
            return "Erreur d'annulation : " . ($result['status'] ?? 'Inconnu') . "\n" . json_encode($result);

        case 'generate_otp':
            $result = callApi($token, array(
                'request' => 'generate_otp',
                'gsm'     => $args['to'],
                'sender'  => $args['sender']
            ));
            // Réponse de l'API : status OK et result OTP_SENT
            if(($result['status'] ?? '') === 'OK' && ($result['result'] ?? '') === 'OTP_SENT')
            {
                return "Code OTP envoyé par SMS au " . $args['to'] . ". Demandez à l'utilisateur de saisir le code reçu.";
            }
            return "Erreur OTP : " . ($result['status'] ?? 'Inconnu') . "\n" . json_encode($result, JSON_UNESCAPED_UNICODE);

        case 'verify_otp':
            $result = callApi($token, array(
                'request' => 'verify_otp',
                'gsm'     => $args['to'],
                'code'    => $args['code']
            ));
            // Réponses de l'API : status OK + result OTP_TRUE (bon code) ou OTP_VERIFIED (code déjà utilisé),
            // status OTP_FALSE (code faux ou expiré, avec remaining_attempts tant que le code est en cours)
            if(($result['status'] ?? '') === 'OK' && ($result['result'] ?? '') === 'OTP_TRUE')
            {
                return "Code OTP valide. Identité confirmée.";
            }
            if(($result['status'] ?? '') === 'OK' && ($result['result'] ?? '') === 'OTP_VERIFIED')
            {
                return "Code OTP REFUSÉ : ce code a déjà été validé le " . ($result['verified_at'] ?? '?') . " et ne peut pas resservir. Rappeler generate_otp pour en envoyer un nouveau.";
            }
            if(($result['status'] ?? '') === 'OTP_FALSE')
            {
                $reste = isset($result['remaining_attempts']) && is_numeric($result['remaining_attempts']) ? (int)$result['remaining_attempts'] : null;
                if($reste === null) return "Code OTP invalide ou expiré.";
                if($reste > 0) return "Code OTP invalide. Essais restants : $reste.";
                return "Code OTP invalide. Plus aucun essai : le code est annulé, rappeler generate_otp pour en envoyer un nouveau.";
            }
            return "Erreur OTP : " . ($result['status'] ?? 'Inconnu');

        case 'count_sms_parts':
            $message = $args['message'] ?? '';
            if($message === '') return "Message vide : 0 part, 0 caractères.";
            $chars = mb_strlen($message, 'UTF-8');
            if(smsvpContientEmoji($message)) {
                return "REFUS PRÉVU : le message contient des émojis. SMS Vert Pro les refuse par défaut (code 'EMOJI_NOT_ALLOWED').\n\nCaractères tapés : $chars\n\nRetirer les émojis puis rappeler count_sms_parts. L'option émojis est activable sur demande auprès du support SMS Vert Pro.";
            }
            $envoye = smsvpTexteEnvoye($message);
            if(trim($envoye) === '') {
                return "ENVOI IMPOSSIBLE : aucun caractère de ce message n'existe dans l'alphabet SMS. Ils seraient supprimés à l'envoi et le SMS serait vide. Réécrire le message en caractères latins.";
            }
            $billingLength = array_sum(smsvpPositions($envoye));
            $parts = smsvpNbSms($envoye);
            $perPart = ($parts <= 1) ? 160 : 153;
            $notes = '';
            if($envoye !== $message) $notes .= "\nTexte envoyé (caractères hors alphabet SMS convertis automatiquement) : " . $envoye;
            if($billingLength !== mb_strlen(str_replace(array("\r\n", "\r"), "\n", $envoye), 'UTF-8')) $notes .= "\nLongueur facturée : $billingLength positions ({ } [ ] | \\ comptent 2)";
            return "Encodage : alphabet SMS (GSM-7)\nCaractères tapés : $chars$notes\nParts (SMS) : $parts\nCapacité par part : $perPart caractères\n\nCoût pour 1 destinataire en France : $parts crédit(s). Pour estimer une campagne, multiplier par le nombre de destinataires.";

        default:
            return "Outil inconnu : " . $toolName;
    }
}

// ─── MCP Protocol (JSON-RPC over stdin/stdout) ──────────────────

function sendResponse($id, $result)
{
    $response = array(
        'jsonrpc' => '2.0',
        'id'      => $id,
        'result'  => $result
    );
    $json = json_encode($response, JSON_UNESCAPED_UNICODE);
    fwrite(STDOUT, $json . "\n");
    fflush(STDOUT);
}

function sendError($id, $code, $message)
{
    $response = array(
        'jsonrpc' => '2.0',
        'id'      => $id,
        'error'   => array('code' => $code, 'message' => $message)
    );
    $json = json_encode($response, JSON_UNESCAPED_UNICODE);
    fwrite(STDOUT, $json . "\n");
    fflush(STDOUT);
}

function sendNotification($method, $params = null)
{
    $msg = array('jsonrpc' => '2.0', 'method' => $method);
    if($params !== null) $msg['params'] = $params;
    $json = json_encode($msg, JSON_UNESCAPED_UNICODE);
    fwrite(STDOUT, $json . "\n");
    fflush(STDOUT);
}

// ─── Main Loop ───────────────────────────────────────────────────

fwrite(STDERR, "[SMS Vert Pro MCP] Serveur démarré. En attente de connexion...\n");

while($line = fgets(STDIN))
{
    $line = trim($line);
    if(empty($line)) continue;

    $request = json_decode($line, true);
    if(!$request || !isset($request['method']))
    {
        continue;
    }

    $id     = isset($request['id']) ? $request['id'] : null;
    $method = $request['method'];
    $params = isset($request['params']) ? $request['params'] : array();

    switch($method)
    {
        // ── Initialisation ──
        case 'initialize':
            sendResponse($id, array(
                'protocolVersion' => '2024-11-05',
                'capabilities'   => array(
                    'tools' => new \stdClass()
                ),
                'serverInfo' => array(
                    'name'    => SERVER_NAME,
                    'version' => SERVER_VERSION
                )
            ));
            break;

        case 'notifications/initialized':
            // Notification client, pas de réponse nécessaire
            fwrite(STDERR, "[SMS Vert Pro MCP] Connexion établie.\n");
            break;

        // ── Liste des outils ──
        case 'tools/list':
            sendResponse($id, array('tools' => $tools));
            break;

        // ── Appel d'un outil ──
        case 'tools/call':
            $toolName = isset($params['name']) ? $params['name'] : '';
            $toolArgs = isset($params['arguments']) ? $params['arguments'] : array();

            fwrite(STDERR, "[SMS Vert Pro MCP] Appel outil : $toolName\n");

            $text = handleTool($toolName, $toolArgs, $apiToken);

            sendResponse($id, array(
                'content' => array(
                    array('type' => 'text', 'text' => $text)
                )
            ));
            break;

        // ── Ping ──
        case 'ping':
            sendResponse($id, new \stdClass());
            break;

        // ── Méthode inconnue ──
        default:
            if($id !== null)
            {
                sendError($id, -32601, 'Méthode non supportée : ' . $method);
            }
            break;
    }
}
