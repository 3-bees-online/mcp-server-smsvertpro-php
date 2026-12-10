<p align="center">
  <img src="logo.png" alt="SMS Vert Pro" width="220" />
</p>

# SMS Vert Pro — Serveur MCP PHP

Serveur [MCP (Model Context Protocol)](https://modelcontextprotocol.io) en **PHP** pour envoyer des SMS professionnels via [SMS Vert Pro](https://www.smsvertpro.com) depuis un client MCP : Claude Desktop, Claude Code, Cursor, Windsurf, etc.

> Also available in [TypeScript/Node.js](https://github.com/3-bees-online/mcp-server-smsvertpro-typescript) (`npx @3-bees-online/mcp-server-smsvertpro`) and [Python](https://github.com/3-bees-online/mcp-server-smsvertpro-python). A hosted version needs no installation: [https://www.smsvertpro.com/mcp/](https://www.smsvertpro.com/serveur-mcp-sms-heberge.php).

## Prérequis

1. **PHP 7.4+** avec les extensions `curl` et `mbstring` activées
2. **Un compte SMS Vert Pro** — [inscription gratuite](https://www.smsvertpro.com/espace-client/?type=1) (10 SMS offerts)
3. **Un token API Bearer** — générez-le dans la [documentation de l'API](https://www.smsvertpro.com/api/doc-v2.php), une fois connecté à votre compte, ou par la requête `generate_token`

## Installation

```bash
git clone https://github.com/3-bees-online/mcp-server-smsvertpro-php.git
cd mcp-server-smsvertpro-php
```

Aucune bibliothèque à installer : un seul fichier PHP.

## Configuration

Le serveur lit votre token dans la variable d'environnement `SMSVERTPRO_API_TOKEN` et s'arrête si elle manque.

### Claude Desktop

Ajoutez dans votre fichier `claude_desktop_config.json` :

```json
{
  "mcpServers": {
    "smsvertpro": {
      "command": "php",
      "args": ["/chemin/vers/server.php"],
      "env": {
        "SMSVERTPRO_API_TOKEN": "votre_token_api_ici"
      }
    }
  }
}
```

### Claude Code

```bash
claude mcp add smsvertpro -e SMSVERTPRO_API_TOKEN=votre_token_api_ici -- php /chemin/vers/server.php
```

## Outils disponibles (10)

| Outil | Description |
|---|---|
| `send_sms` | Envoyer un SMS, immédiat ou programmé (`delay`) ; `cancellable` garde un envoi programmé annulable |
| `check_credits` | Consulter le solde de crédits |
| `get_delivery_report` | Rapport de remise d'une campagne |
| `get_responses` | Réponses SMS reçues (bidirectionnel) |
| `verify_number` | Vérifier le format des numéros d'une liste |
| `get_blacklist` | Liste des désabonnements (STOP) |
| `generate_otp` | Envoyer un code OTP à 6 chiffres, valable 5 minutes |
| `verify_otp` | Vérifier un code OTP (OTP_TRUE, OTP_FALSE avec les essais restants, OTP_VERIFIED pour un code déjà utilisé) |
| `cancel_sms` | Annuler un envoi programmé avec `cancellable` qui n'est pas encore parti |
| `count_sms_parts` | Compter les SMS d'un texte tel que l'API l'enverra (accents convertis), sans rien envoyer |

## Exemples d'utilisation

Une fois le serveur MCP connecté, demandez simplement à votre agent IA :

- *"Envoie un SMS au 33612345678 pour annoncer notre promo de printemps -20%"*
- *"Combien de crédits SMS il me reste ?"*
- *"Vérifie si le SMS de la campagne 12345 a été délivré"*
- *"Envoie un code OTP au 33698765432 pour confirmer l'inscription"*

L'agent IA utilisera automatiquement les bons outils avec les bons paramètres.

## Format des numéros

Les numéros de téléphone doivent être au **format international sans le `+`** :
- France : `33612345678` (pas `0612345678`, pas `+33612345678`)
- Belgique : `32470123456`
- Suisse : `41791234567`

## Sécurité

- Votre token API reste sur votre machine, il n'est jamais partagé avec l'agent IA
- Le serveur MCP communique uniquement avec `https://www.smsvertpro.com/api/v2/`
- Un SMS commercial (promotion, publicité) doit porter la mention `STOP 36173` à la fin du message (obligation légale). Sur la route marketing, elle est ajoutée si elle manque ; mieux vaut l'écrire pour compter juste
- La liste noire (désabonnements) est respectée automatiquement par la plateforme

## Liens

- [SMS Vert Pro](https://www.smsvertpro.com)
- [Documentation API V2](https://www.smsvertpro.com/api/doc-v2.php)
- [Serveur MCP en PHP](https://www.smsvertpro.com/serveur-mcp-sms-php.php)
- [Intégration IA](https://www.smsvertpro.com/integration-ia/)
- [Tarifs SMS](https://www.smsvertpro.com/tarifs/)

## Licence

MIT — Voir [LICENSE](LICENSE)
