<?php

namespace Tabrasschaat\AuthClient;

/** Wat de aanmeldserver over de aangemelde persoon vertelt. Velden buiten de gevraagde scopes zijn null. */
final readonly class Identity
{
    /**
     * @param  string  $id  Vast ID van deze persoon binnen deze app; bewaar dit bij de gebruiker
     * @param  list<array{id: string, name: string, role: string, primary: bool}>|null  $classes
     */
    public function __construct(
        public string $id,
        public string $accountType,
        public ?string $name,
        public ?string $givenName,
        public ?string $familyName,
        public ?string $email,
        public ?array $classes,
    ) {}

    public function isTeacher(): bool
    {
        return $this->accountType === 'teacher';
    }

    public function isStudent(): bool
    {
        return $this->accountType === 'student';
    }
}
