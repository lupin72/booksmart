<?php

namespace App\Bookmarking\Domain;

interface ImportRepository
{
    public function nextIdentity(): ImportId;

    public function find(ImportId $id): ?Import;

    public function save(Import $import): void;
}
