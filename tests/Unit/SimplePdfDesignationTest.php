<?php

namespace Tests\Unit;

use App\Support\SimplePdf;
use PHPUnit\Framework\TestCase;

class SimplePdfDesignationTest extends TestCase
{
    public function test_a_parenthetical_title_is_split_onto_its_own_line(): void
    {
        $this->assertSame(['Senior Personnel Specialist', '(Senior Human Resource Specialist)'], SimplePdf::splitDesignation('Senior Personnel Specialist (Senior Human Resource Specialist)'));
        $this->assertSame(['Director II', null], SimplePdf::splitDesignation('Director II'));
        $this->assertSame(['Director II', '(OIC)'], SimplePdf::splitDesignation('Director II (OIC)'));
        $this->assertSame(['', null], SimplePdf::splitDesignation(''));
    }
}
