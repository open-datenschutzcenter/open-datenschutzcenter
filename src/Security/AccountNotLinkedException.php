<?php

namespace App\Security;

use Symfony\Component\Security\Core\Exception\AuthenticationException;

/** The sign-in was successful in Keycloak, but an administrator has to assign it to the existing account first. */
class AccountNotLinkedException extends AuthenticationException
{
}
