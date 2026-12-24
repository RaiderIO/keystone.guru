<?php

namespace Tests\Fixtures\View;

use Illuminate\View\Component;

class PartialComponent extends Component
{
    public function render(): string
    {
        return 'partial';
    }
}
