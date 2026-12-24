<?php

/*
| Route names the browser knows. Pages for travellers get only their own, so
| they load faster and don't list the addresses of the app.
*/

return [
    'groups' => [
        'public' => ['public.*'],
    ],
];
