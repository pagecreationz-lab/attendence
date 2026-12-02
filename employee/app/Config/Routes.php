<?php

$routes->get('/', static function () {
    return service('response')->setStatusCode(404)->setBody('Employee self-service portal is disabled.');
});
