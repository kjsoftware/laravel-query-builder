<?php

namespace Spatie\QueryBuilder\Mappings;

class Column
{
    public string $name;

    public function __construct(string $name)
    {
        $this->name = $name;
    }
}
