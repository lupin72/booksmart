<?php

use Illuminate\Support\Facades\DB;

test('the database is PostgreSQL with pgvector enabled', function () {
    expect(DB::connection()->getDriverName())->toBe('pgsql');

    $distance = DB::selectOne("select '[1,0]'::vector <=> '[0,1]'::vector as distance")->distance;

    expect((float) $distance)->toBe(1.0);
});
