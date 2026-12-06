<?php
/** Restrict each community endpoint to its declared HTTP methods and handler. */
$communityRoutes = [
    '/discover/next' => ['Matching', 'GET'],
    '/discover/respond' => ['Matching', 'POST'],
    '/inbox' => ['Matching', 'GET'],
    '/matches' => ['Matching', 'GET'],
    '/daily' => ['Daily', 'GET'],
    '/daily/settings' => ['Daily', 'PUT'],
    '/daily/draw' => ['Daily', 'POST'],
    '/daily/match' => ['Daily', 'POST'],
    '/daily/pass' => ['Daily', 'POST'],
    '/blocks' => ['Social', 'GET, POST'],
    '/reports' => ['Social', 'POST'],
    '/notifications' => ['Social', 'GET'],
    '/notifications/read' => ['Social', 'POST'],
];
if (preg_match('~^/matches/[1-9][0-9]{0,9}$~D', $route)) {
    return ['Matching', 'DELETE'];
}
if (preg_match('~^/blocks/[1-9][0-9]{0,9}$~D', $route)) {
    return ['Social', 'DELETE'];
}
if (preg_match('~^/posts/[1-9][0-9]{0,9}/resonate$~D', $route)) {
    return ['Social', 'POST, DELETE'];
}
return $communityRoutes[$route] ?? null;
