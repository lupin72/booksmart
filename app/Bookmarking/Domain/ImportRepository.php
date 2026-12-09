<?php

namespace App\Bookmarking\Domain;

interface ImportRepository
{
    public function nextIdentity(): ImportId;

    public function find(ImportId $id): ?Import;

    /**
     * @throws ImportStoppedMeanwhile when the stored Import is no longer running
     */
    public function save(Import $import): void;
}
