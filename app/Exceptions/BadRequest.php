<?php

namespace App\Exceptions;

/** HTTP 400: Controllers\Base shows the error page with this code. */
class BadRequest extends \Gelembjuk\EasyApp\Exceptions\Exception {
    public function __construct($message = '')
    {
        parent::__construct($message ?: 'Bad request', 400);
    }
}
