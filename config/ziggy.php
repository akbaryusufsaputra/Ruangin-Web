<?php

/*
| Ziggy writes route URLs into every page's HTML. Visitors who are not signed in get only the
| public routes below (resources/views/app.blade.php), so public pages do not list the
| /backend admin URLs. Add a route here when a public page starts calling route() for it.
*/

return [
    'groups' => [
        'guest' => [
            'landing',
            'privacy',
            'terms',
            'account-deletion',
            'account-deletion.store',
            'login',
            'password.request',
            'password.email',
            'password.reset',
            'password.update',
            'password.changed',
        ],
    ],
];
