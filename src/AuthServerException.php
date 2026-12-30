<?php

namespace Tabrasschaat\AuthClient;

use RuntimeException;

/** Aanmelden of gegevens ophalen is mislukt. De boodschap is voor het logboek, niet voor de gebruiker. */
class AuthServerException extends RuntimeException {}
