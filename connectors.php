<?php
// connectors.php — catalog of third-party (MCP-style) connectors an agent can use,
// plus helpers to load/save per-agent connections and describe them to the AI.
// Self-contained (no other includes); load with require_once.

/**
 * The connector catalog. Each entry:
 *   name, category, color (badge), initials, desc, capabilities (told to the AI),
 *   fields[] => [key, label, type, placeholder, required, validate(regex|null)]
 */
function connector_catalog(): array {
    return [
        'gmail' => [
            'name' => 'Gmail', 'category' => 'Email', 'color' => '#EA4335', 'initials' => 'GM',
            'desc' => 'Read, search and send email on the user’s behalf.',
            'capabilities' => 'search the inbox, read messages, send email and create drafts',
            'fields' => [
                ['key' => 'access_token', 'label' => 'OAuth access token', 'type' => 'password',
                 'placeholder' => 'ya29.…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
            ],
        ],
        'gcalendar' => [
            'name' => 'Google Calendar', 'category' => 'Scheduling', 'color' => '#4285F4', 'initials' => 'GC',
            'desc' => 'View and manage calendar events and availability.',
            'capabilities' => 'list events, create and update events, and find free slots',
            'fields' => [
                ['key' => 'access_token', 'label' => 'OAuth access token', 'type' => 'password',
                 'placeholder' => 'ya29.…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
            ],
        ],
        'gdrive' => [
            'name' => 'Google Drive', 'category' => 'Files', 'color' => '#1FA463', 'initials' => 'GD',
            'desc' => 'Search, read and create documents and files.',
            'capabilities' => 'search files, read documents, and create or share files',
            'fields' => [
                ['key' => 'access_token', 'label' => 'OAuth access token', 'type' => 'password',
                 'placeholder' => 'ya29.…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
            ],
        ],
        'slack' => [
            'name' => 'Slack', 'category' => 'Messaging', 'color' => '#611F69', 'initials' => 'SL',
            'desc' => 'Read channels and post messages to your workspace.',
            'capabilities' => 'read channel history, post messages and DM users',
            'fields' => [
                ['key' => 'bot_token', 'label' => 'Bot token', 'type' => 'password',
                 'placeholder' => 'xoxb-…', 'required' => true, 'validate' => '/^xoxb-[A-Za-z0-9-]+$/'],
            ],
        ],
        'github' => [
            'name' => 'GitHub', 'category' => 'Developer', 'color' => '#24292F', 'initials' => 'GH',
            'desc' => 'Work with repositories, issues and pull requests.',
            'capabilities' => 'read repositories, open and comment on issues and pull requests',
            'fields' => [
                ['key' => 'token', 'label' => 'Personal access token', 'type' => 'password',
                 'placeholder' => 'ghp_… or github_pat_…', 'required' => true,
                 'validate' => '/^(ghp_[A-Za-z0-9]{20,}|github_pat_[A-Za-z0-9_]{20,})$/'],
            ],
        ],
        'notion' => [
            'name' => 'Notion', 'category' => 'Docs', 'color' => '#111111', 'initials' => 'NO',
            'desc' => 'Search, read and create pages and databases.',
            'capabilities' => 'search pages, read and create pages, and update databases',
            'fields' => [
                ['key' => 'token', 'label' => 'Integration token', 'type' => 'password',
                 'placeholder' => 'secret_… or ntn_…', 'required' => true,
                 'validate' => '/^(secret_[A-Za-z0-9]{20,}|ntn_[A-Za-z0-9]{20,})$/'],
            ],
        ],
        'jira' => [
            'name' => 'Jira', 'category' => 'Project mgmt', 'color' => '#0052CC', 'initials' => 'JR',
            'desc' => 'Read and manage issues and tickets.',
            'capabilities' => 'read, create and transition issues',
            'fields' => [
                ['key' => 'site', 'label' => 'Site domain', 'type' => 'text',
                 'placeholder' => 'yourteam.atlassian.net', 'required' => true, 'validate' => '/^[A-Za-z0-9.\-]+$/'],
                ['key' => 'email', 'label' => 'Account email', 'type' => 'text',
                 'placeholder' => 'you@company.com', 'required' => true, 'validate' => '/^[^@\s]+@[^@\s]+\.[^@\s]+$/'],
                ['key' => 'api_token', 'label' => 'API token', 'type' => 'password',
                 'placeholder' => 'ATATT…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{10,}$/'],
            ],
        ],
        'hubspot' => [
            'name' => 'HubSpot', 'category' => 'CRM', 'color' => '#FF7A59', 'initials' => 'HS',
            'desc' => 'Look up and update CRM contacts and deals.',
            'capabilities' => 'read contacts and deals, and create or update records',
            'fields' => [
                ['key' => 'private_app_token', 'label' => 'Private app token', 'type' => 'password',
                 'placeholder' => 'pat-…', 'required' => true, 'validate' => '/^pat-[A-Za-z0-9\-]+$/'],
            ],
        ],
        'stripe' => [
            'name' => 'Stripe', 'category' => 'Payments', 'color' => '#635BFF', 'initials' => 'ST',
            'desc' => 'Look up customers, payments and issue refunds.',
            'capabilities' => 'look up customers and payments, and create refunds',
            'fields' => [
                ['key' => 'secret_key', 'label' => 'Secret key', 'type' => 'password',
                 'placeholder' => 'sk_live_… or sk_test_…', 'required' => true,
                 'validate' => '/^sk_(live|test)_[A-Za-z0-9]{10,}$/'],
            ],
        ],
        'meta_ads' => [
            'name' => 'Meta Ads', 'category' => 'Advertising', 'color' => '#1877F2', 'initials' => 'MA',
            'desc' => 'Manage Facebook & Instagram ad campaigns and insights.',
            'capabilities' => 'read campaigns, ad sets and performance insights, and create or pause ads',
            'fields' => [
                ['key' => 'access_token', 'label' => 'Access token', 'type' => 'password',
                 'placeholder' => 'EAAB…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
                ['key' => 'ad_account_id', 'label' => 'Ad account ID', 'type' => 'text',
                 'placeholder' => 'act_1234567890', 'required' => true, 'validate' => '/^act_\d+$/'],
            ],
        ],
        'google_ads' => [
            'name' => 'Google Ads', 'category' => 'Advertising', 'color' => '#4285F4', 'initials' => 'GA',
            'desc' => 'Manage search & display campaigns and reporting.',
            'capabilities' => 'read campaigns and metrics, adjust budgets, and pause or enable ads',
            'fields' => [
                ['key' => 'developer_token', 'label' => 'Developer token', 'type' => 'password',
                 'placeholder' => 'Developer token', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{10,}$/'],
                ['key' => 'customer_id', 'label' => 'Customer ID', 'type' => 'text',
                 'placeholder' => '123-456-7890', 'required' => true, 'validate' => '/^\d{3}-?\d{3}-?\d{4}$/'],
                ['key' => 'access_token', 'label' => 'OAuth access token', 'type' => 'password',
                 'placeholder' => 'ya29.…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
            ],
        ],
        'linkedin_ads' => [
            'name' => 'LinkedIn Ads', 'category' => 'Advertising', 'color' => '#0A66C2', 'initials' => 'LI',
            'desc' => 'Manage LinkedIn campaigns and lead-gen forms.',
            'capabilities' => 'read campaign analytics and manage sponsored content',
            'fields' => [
                ['key' => 'access_token', 'label' => 'OAuth access token', 'type' => 'password',
                 'placeholder' => 'AQV…', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
            ],
        ],
        'tiktok_ads' => [
            'name' => 'TikTok Ads', 'category' => 'Advertising', 'color' => '#111111', 'initials' => 'TT',
            'desc' => 'Manage TikTok ad campaigns and analytics.',
            'capabilities' => 'read campaign performance and create or pause ads',
            'fields' => [
                ['key' => 'access_token', 'label' => 'Access token', 'type' => 'password',
                 'placeholder' => 'Access token', 'required' => true, 'validate' => '/^[A-Za-z0-9._\-]{20,}$/'],
                ['key' => 'advertiser_id', 'label' => 'Advertiser ID', 'type' => 'text',
                 'placeholder' => '69xxxxxxxxxxxxx', 'required' => true, 'validate' => '/^\d{6,}$/'],
            ],
        ],
        'x_ads' => [
            'name' => 'X (Twitter)', 'category' => 'Social', 'color' => '#111111', 'initials' => 'X',
            'desc' => 'Read and post on X, and manage promoted posts.',
            'capabilities' => 'read timelines, post tweets and read engagement metrics',
            'fields' => [
                ['key' => 'bearer_token', 'label' => 'Bearer token', 'type' => 'password',
                 'placeholder' => 'AAAA…', 'required' => true, 'validate' => '/^[A-Za-z0-9%._\-]{20,}$/'],
            ],
        ],
        'shopify' => [
            'name' => 'Shopify', 'category' => 'E-commerce', 'color' => '#95BF47', 'initials' => 'SH',
            'desc' => 'Read orders, products and customers from your store.',
            'capabilities' => 'read orders and products, and create or update products',
            'fields' => [
                ['key' => 'shop', 'label' => 'Store domain', 'type' => 'text',
                 'placeholder' => 'yourstore.myshopify.com', 'required' => true, 'validate' => '/^[A-Za-z0-9\-]+\.myshopify\.com$/'],
                ['key' => 'admin_token', 'label' => 'Admin API access token', 'type' => 'password',
                 'placeholder' => 'shpat_…', 'required' => true, 'validate' => '/^shpat_[A-Za-z0-9]+$/'],
            ],
        ],
        'salesforce' => [
            'name' => 'Salesforce', 'category' => 'CRM', 'color' => '#00A1E0', 'initials' => 'SF',
            'desc' => 'Read and update CRM records, leads and opportunities.',
            'capabilities' => 'query and update records, leads and opportunities',
            'fields' => [
                ['key' => 'instance_url', 'label' => 'Instance URL', 'type' => 'text',
                 'placeholder' => 'https://yourorg.my.salesforce.com', 'required' => true, 'validate' => '#^https://[A-Za-z0-9.\-]+$#'],
                ['key' => 'access_token', 'label' => 'Access token', 'type' => 'password',
                 'placeholder' => '00D…', 'required' => true, 'validate' => '/^[A-Za-z0-9!._\-]{20,}$/'],
            ],
        ],
        'mailchimp' => [
            'name' => 'Mailchimp', 'category' => 'Email marketing', 'color' => '#E0A800', 'initials' => 'MC',
            'desc' => 'Manage audiences and email campaigns.',
            'capabilities' => 'read audiences, add subscribers and create campaigns',
            'fields' => [
                ['key' => 'api_key', 'label' => 'API key', 'type' => 'password',
                 'placeholder' => 'xxxxxxxx-us21', 'required' => true, 'validate' => '/^[A-Za-z0-9]+-[a-z]{2}\d{1,2}$/'],
            ],
        ],
    ];
}

/** OAuth2 provider endpoints (authorize/token) for "Connect with…" logins. */
function oauth_providers(): array {
    return [
        'google'     => ['auth' => 'https://accounts.google.com/o/oauth2/v2/auth', 'token' => 'https://oauth2.googleapis.com/token', 'token_auth' => 'body', 'extra' => ['access_type' => 'offline', 'prompt' => 'consent']],
        'facebook'   => ['auth' => 'https://www.facebook.com/v19.0/dialog/oauth', 'token' => 'https://graph.facebook.com/v19.0/oauth/access_token', 'token_auth' => 'body', 'extra' => []],
        'github'     => ['auth' => 'https://github.com/login/oauth/authorize', 'token' => 'https://github.com/login/oauth/access_token', 'token_auth' => 'body', 'extra' => [], 'accept_json' => true],
        'slack'      => ['auth' => 'https://slack.com/oauth/v2/authorize', 'token' => 'https://slack.com/api/oauth.v2.access', 'token_auth' => 'body', 'extra' => []],
        'notion'     => ['auth' => 'https://api.notion.com/v1/oauth/authorize', 'token' => 'https://api.notion.com/v1/oauth/token', 'token_auth' => 'basic', 'extra' => ['owner' => 'user']],
        'linkedin'   => ['auth' => 'https://www.linkedin.com/oauth/v2/authorization', 'token' => 'https://www.linkedin.com/oauth/v2/accessToken', 'token_auth' => 'body', 'extra' => []],
        'hubspot'    => ['auth' => 'https://app.hubspot.com/oauth/authorize', 'token' => 'https://api.hubapi.com/oauth/v1/token', 'token_auth' => 'body', 'extra' => []],
        'mailchimp'  => ['auth' => 'https://login.mailchimp.com/oauth2/authorize', 'token' => 'https://login.mailchimp.com/oauth2/token', 'token_auth' => 'body', 'extra' => []],
        'salesforce' => ['auth' => 'https://login.salesforce.com/services/oauth2/authorize', 'token' => 'https://login.salesforce.com/services/oauth2/token', 'token_auth' => 'body', 'extra' => []],
        'atlassian'  => ['auth' => 'https://auth.atlassian.com/authorize', 'token' => 'https://auth.atlassian.com/oauth/token', 'token_auth' => 'body', 'extra' => ['audience' => 'api.atlassian.com', 'prompt' => 'consent']],
        'stripe'     => ['auth' => 'https://connect.stripe.com/oauth/authorize', 'token' => 'https://connect.stripe.com/oauth/token', 'token_auth' => 'body', 'extra' => []],
    ];
}

/** connector_key => [provider, scope] mapping for OAuth logins. */
function connector_provider_map(): array {
    return [
        'gmail'        => ['google', 'https://www.googleapis.com/auth/gmail.modify'],
        'gcalendar'    => ['google', 'https://www.googleapis.com/auth/calendar'],
        'gdrive'       => ['google', 'https://www.googleapis.com/auth/drive'],
        'google_ads'   => ['google', 'https://www.googleapis.com/auth/adwords'],
        'meta_ads'     => ['facebook', 'ads_read,ads_management,business_management'],
        'github'       => ['github', 'repo read:org'],
        'slack'        => ['slack', 'channels:read,channels:history,chat:write'],
        'notion'       => ['notion', ''],
        'linkedin_ads' => ['linkedin', 'r_ads rw_ads r_ads_reporting'],
        'hubspot'      => ['hubspot', 'crm.objects.contacts.read crm.objects.deals.read'],
        'mailchimp'    => ['mailchimp', ''],
        'salesforce'   => ['salesforce', 'api refresh_token'],
        'jira'         => ['atlassian', 'read:jira-work write:jira-work offline_access'],
        'stripe'       => ['stripe', 'read_write'],
    ];
}

/**
 * Resolve the full OAuth config for a connector key, merged with app credentials.
 * Returns null if this connector has no OAuth login defined.
 */
function connector_oauth_config(string $key): ?array {
    global $OAUTH;
    $map = connector_provider_map();
    if (!isset($map[$key])) { return null; }
    [$provider, $scope] = $map[$key];
    $providers = oauth_providers();
    if (!isset($providers[$provider])) { return null; }
    $creds = (isset($OAUTH) && isset($OAUTH[$provider])) ? $OAUTH[$provider] : ['client_id' => '', 'client_secret' => ''];
    return array_merge($providers[$provider], [
        'provider'      => $provider,
        'scope'         => $scope,
        'client_id'     => $creds['client_id'] ?? '',
        'client_secret' => $creds['client_secret'] ?? '',
    ]);
}

/** Load an agent's connector rows as connector_key => row (enabled, config[], status). */
function agent_connectors_map(mysqli $mysqli, int $agentId): array {
    $out = [];
    $stmt = $mysqli->prepare('SELECT connector_key, enabled, config, status FROM agent_connectors WHERE agent_id = ?');
    $stmt->bind_param('i', $agentId);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $cfg = json_decode($row['config'] ?? '{}', true);
        $out[$row['connector_key']] = [
            'enabled' => (int) $row['enabled'] === 1,
            'config'  => is_array($cfg) ? $cfg : [],
            'status'  => $row['status'],
        ];
    }
    $stmt->close();
    return $out;
}

/**
 * Validate a connector's submitted fields. Returns [status, cleanConfig].
 * status: 'connected' (all good), 'error' (something invalid/missing).
 */
function validate_connector(array $def, array $input): array {
    $clean = [];
    $ok = true;
    foreach ($def['fields'] as $f) {
        $val = trim((string) ($input[$f['key']] ?? ''));
        $clean[$f['key']] = $val;
        if (($f['required'] ?? false) && $val === '') { $ok = false; continue; }
        if ($val !== '' && !empty($f['validate']) && !preg_match($f['validate'], $val)) { $ok = false; }
    }
    return [$ok ? 'connected' : 'error', $clean];
}

/**
 * A prompt section describing the agent's ENABLED, connected connectors so the AI
 * knows which external tools it can use to get the job done.
 */
function agent_connectors_prompt(mysqli $mysqli, int $agentId): string {
    $cat  = connector_catalog();
    $rows = agent_connectors_map($mysqli, $agentId);
    $lines = [];
    foreach ($rows as $key => $row) {
        if (!$row['enabled'] || !isset($cat[$key])) { continue; }
        $lines[] = '- ' . $cat[$key]['name'] . ' — you can ' . $cat[$key]['capabilities'] . '.';
    }
    if (!$lines) { return ''; }
    return "CONNECTORS (external tools connected to you — use them to complete tasks when relevant, " .
           "and clearly state which connector you used and what you did):\n" . implode("\n", $lines);
}
