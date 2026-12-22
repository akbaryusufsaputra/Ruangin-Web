<?php

/*
 * Role types, med-expo style. SketYuk! has one panel audience; mobile app users
 * live in the same users table (user_type = mobile) and hold no panel role.
 */
return [
    'user_types' => [
        ['label' => 'Administrator', 'value' => 'Administrator'],
        /* Mobile-app accounts; not a panel type, holds no permissions. */
        ['label' => 'Mobile', 'value' => 'Mobile'],
    ],

    /* Allow-list of role types that may sign in to /backend. */
    'panel_types' => [
        'Administrator',
    ],

    /* Permission catalogue per type, read through user_access_tree(). */
    'access_config' => [
        'Administrator' => 'user-access',
    ],

    /* Roles whose name and existence are fixed (seeded, referenced in code). */
    'locked_slugs' => ['super-admin', 'admin', 'staff'],

    'super_admin_slug' => 'super-admin',
];
