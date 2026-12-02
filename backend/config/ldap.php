<?php

/**
 * Config de directorytree/ldaprecord-laravel para el login institucional (LDAP/AD
 * de la UMAG) desde el login (LoginView.vue) — ver LdapAuthController. Sin LDAP_HOST
 * configurado, el controller rechaza limpio antes de intentar conectar (ver
 * .env.example) — por eso 'hosts' cae a un array vacío por default, a diferencia
 * del stub del paquete que trae '127.0.0.1' hardcodeado (con eso, el chequeo de
 * "no configurado" nunca detectaría el caso sin configurar).
 *
 * attributes.user/attributes.email son propios (no del paquete) y a propósito NO
 * viven dentro de connections.default — LdapRecord valida esa sub-key contra un
 * esquema fijo y rechaza cualquier clave que no reconozca ("Option X does not
 * exist"), así que cualquier dato propio de LdapAuthController tiene que ir afuera.
 * No sabemos todavía el esquema real del directorio de la UMAG (podría ser Active
 * Directory con sAMAccountName, OpenLDAP con uid, etc.) — cuando se tengan los
 * datos reales, alcanza con ajustar esas dos variables de entorno, sin tocar código.
 */
return [
    'default' => env('LDAP_CONNECTION', 'default'),

    'connections' => [
        'default' => [
            'hosts' => array_filter(explode(',', (string) env('LDAP_HOST', ''))),
            'username' => env('LDAP_BIND_USERNAME'),
            'password' => env('LDAP_BIND_PASSWORD'),
            // Sin LDAP_PORT: 636 con LDAPS, 389 en los demás casos.
            'port' => (int) (env('LDAP_PORT') ?: (env('LDAP_TLS') ? 636 : 389)),
            'base_dn' => env('LDAP_BASE_DN', ''),
            'timeout' => (int) env('LDAP_TIMEOUT', 5),
            // LDAP_TLS es LDAPS (ldaps://, normalmente puerto 636); LDAP_STARTTLS cifra
            // una conexión normal (puerto 389). Se usa uno de los dos.
            'use_tls' => (bool) env('LDAP_TLS', false),
            'use_starttls' => (bool) env('LDAP_STARTTLS', false),
            'use_sasl' => (bool) env('LDAP_SASL', false),
            'sasl_options' => [],
        ],
    ],

    // Modo directo (sin cuenta de servicio): con LDAP_BIND_USERNAME vacío y una plantilla
    // con {usuario}, como «uid={usuario},ou=personas,dc=umag,dc=cl», la persona entra con
    // su propio DN (ver LdapDirectorio::modoDirecto). Va afuera de connections.default
    // por lo mismo que attributes. Con cuenta de servicio configurada se ignora.
    'user_dn' => env('LDAP_USER_DN') ?: null,

    // Se entra con el nombre de usuario (uid), no con el correo: el correo ('email') solo
    // se lee para encontrar la cuenta de BiblioUMAG. Con `?:` una variable definida pero
    // vacía (como la deja Docker Compose) también cae al valor por defecto.
    // LdapDirectorio los pasa a minúscula.
    'attributes' => [
        'user' => env('LDAP_USER_ATTRIBUTE') ?: 'uid',
        'email' => env('LDAP_EMAIL_ATTRIBUTE') ?: 'mail',
    ],

    'logging' => [
        'enabled' => (bool) env('LDAP_LOGGING', false),
        'channel' => env('LOG_CHANNEL', 'stack'),
        'level' => env('LOG_LEVEL', 'info'),
    ],

    'cache' => [
        'enabled' => (bool) env('LDAP_CACHE', false),
        'driver' => env('CACHE_DRIVER', 'file'),
    ],
];
