<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Dashboard;

use Orchid\Screen\Layouts\Chart;

class ThroughputLineChart extends Chart
{
    protected $type = self::TYPE_LINE;

    protected $height = 260;

    protected $colors = ['#4F46E5', '#10B981', '#F59E0B', '#64748B'];

    protected $target = 'chart_throughput';

    protected $lineOptions = [
        'spline' => 0,
        'regionFill' => 0,
        'hideDots' => 0,
        'hideLine' => 0,
        'heatline' => 0,
        'dotSize' => 3,
    ];
}
