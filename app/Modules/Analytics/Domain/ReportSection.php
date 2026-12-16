<?php

namespace App\Modules\Analytics\Domain;

/**
 * The dashboards of docs/08, section 2, plus the data-quality view of section 7.
 */
enum ReportSection: string
{
    case Overview = 'overview';
    case Demand = 'demand';
    case Salary = 'salary';
    case Location = 'location';
    case Sources = 'sources';
    case Funnel = 'funnel';
    case Quality = 'quality';

    public function label(): string
    {
        return match ($this) {
            self::Overview => 'Market overview',
            self::Demand => 'Roles and skills',
            self::Salary => 'Salary',
            self::Location => 'Location and work mode',
            self::Sources => 'Source coverage',
            self::Funnel => 'My funnel',
            self::Quality => 'Data quality',
        };
    }
}
