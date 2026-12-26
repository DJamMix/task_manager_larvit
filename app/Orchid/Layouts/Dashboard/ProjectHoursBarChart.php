<?php

declare(strict_types=1);

namespace App\Orchid\Layouts\Dashboard;

use Orchid\Screen\Layouts\Chart;

class ProjectHoursBarChart extends Chart
{
    protected $type = self::TYPE_BAR;

    protected $height = 260;

    protected $colors = ['#4F46E5', '#10B981', '#F59E0B', '#64748B'];

    protected $target = 'chart_projects_hours';
}
