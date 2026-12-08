@extends('admin.growth.layout')

@section('growth-module-content')
<div class="gm-grid">
    <x-admin.stat-card
        :label="__('Attributed revenue')"
        :value="number_format((float) ($attributionSummary['attributed_revenue'] ?? 0), 2)"
        icon="mdi-cash-multiple"
        tone="success"
        :help="__('Revenue linked to tracked growth touches.')" />
    <x-admin.stat-card
        :label="__('30d revenue lift')"
        :value="number_format((float) ($attributionSummary['lift_revenue_30d'] ?? 0), 2)"
        icon="mdi-trending-up"
        :help="__('Recent attributed revenue linked to growth actions.')" />
    <x-admin.stat-card
        :label="__('Average churn risk')"
        :value="number_format((float) ($predictiveSummary['avg_churn_risk'] ?? 0), 2)"
        icon="mdi-account-alert-outline"
        tone="warning"
        :help="__('Average predicted churn score across the current customer snapshot.')" />
    <x-admin.stat-card
        :label="__('Average 90d retention')"
        :value="number_format((float) ($cohortSummary['average_retention_90d'] ?? 0), 2).'%'"
        icon="mdi-account-heart-outline"
        tone="success"
        :help="__('Average repeat retention across recent customer cohorts.')" />
</div>

<div class="gm-section-heading">
    <div>
        <h3>{{ __('Campaign performance') }}</h3>
        <p>{{ __('Start with revenue and experiment results before opening deeper customer-health signals.') }}</p>
    </div>
</div>

<div class="gm-two">
    <section class="gm-panel">
        <div class="gm-section"><div><h4>{{ __('Attribution breakdown') }}</h4><div class="gm-mini">{{ __('Top campaigns by attributed revenue, profit, weighted gross margin, and conversions. Up to 12 rows are shown in this snapshot.') }}</div></div></div>
        @if($attributionBreakdown->isEmpty())
            <div class="gm-empty">{{ __('No attribution rows yet.') }}</div>
        @else
            <div class="table-responsive"><table class="gm-table"><thead><tr><th>{{ __('Campaign') }}</th><th>{{ __('Attributed revenue') }}</th><th>{{ __('Attributed profit') }}</th><th>{{ __('Gross margin') }}</th><th>{{ __('Orders') }}</th><th>{{ __('Touches') }}</th></tr></thead><tbody>
            @foreach($attributionBreakdown->take(12) as $row)
                <tr>
                    <td>{{ $row['campaign_name'] ?? __('Unassigned') }}</td>
                    <td>{{ number_format((float) ($row['revenue'] ?? 0), 2) }}</td>
                    <td>{{ number_format((float) ($row['profit'] ?? 0), 2) }}</td>
                    <td>{{ ($row['gross_margin_percent'] ?? null) === null ? __('N/A') : number_format((float) $row['gross_margin_percent'], 2).'%' }}</td>
                    <td>{{ $row['orders'] ?? 0 }}</td>
                    <td>{{ $row['touches'] ?? 0 }}</td>
                </tr>
            @endforeach
            </tbody></table></div>
        @endif
    </section>

    <section class="gm-panel">
        <div class="gm-section"><div><h4>{{ __('Experiment performance') }}</h4><div class="gm-mini">{{ __('Compare active variants using messages, conversions, and revenue from the current insights snapshot.') }}</div></div></div>
        @if($experimentPerformance->isEmpty())
            <div class="gm-empty">{{ __('No experiment performance yet.') }}</div>
        @else
            <div class="table-responsive"><table class="gm-table"><thead><tr><th>{{ __('Experiment') }}</th><th>{{ __('Messages') }}</th><th>{{ __('Conversions') }}</th><th>{{ __('Revenue') }}</th></tr></thead><tbody>
            @foreach($experimentPerformance as $row)
                <tr><td>{{ $row['name'] ?? $row['experiment_name'] ?? '—' }}</td><td>{{ $row['messages'] ?? $row['message_count'] ?? 0 }}</td><td>{{ $row['conversions'] ?? $row['conversion_count'] ?? 0 }}</td><td>{{ number_format((float) ($row['revenue'] ?? 0), 2) }}</td></tr>
            @endforeach
            </tbody></table></div>
            @if(method_exists($experiments, 'links'))
                <div class="mt-3">{{ $experiments->fragment('growth-experiment-performance')->links() }}</div>
            @endif
        @endif
    </section>
</div>

<div class="gm-section-heading">
    <div>
        <h3>{{ __('Customer health') }}</h3>
        <p>{{ __('Use retention and risk signals to decide which customer journeys deserve attention next.') }}</p>
    </div>
</div>

<div class="gm-two">
    <section class="gm-panel">
        <div class="gm-section"><div><h4>{{ __('Cohort retention') }}</h4><div class="gm-mini">{{ __('Recent customer groups and their repeat activity. Up to 12 cohorts are shown in this snapshot.') }}</div></div></div>
        @if($cohortRows->isEmpty())
            <div class="gm-empty">{{ __('No cohort snapshots yet.') }}</div>
        @else
            <div class="table-responsive"><table class="gm-table"><thead><tr><th>{{ __('Cohort') }}</th><th>{{ __('Customers') }}</th><th>{{ __('30d') }}</th><th>{{ __('60d') }}</th><th>{{ __('90d') }}</th></tr></thead><tbody>
            @foreach($cohortRows->take(12) as $row)
                <tr><td>{{ $row['label'] ?? $row['cohort_label'] ?? '—' }}</td><td>{{ $row['customers'] ?? $row['customer_count'] ?? 0 }}</td><td>{{ number_format((float) ($row['retention_30d'] ?? 0), 2) }}%</td><td>{{ number_format((float) ($row['retention_60d'] ?? 0), 2) }}%</td><td>{{ number_format((float) ($row['retention_90d'] ?? 0), 2) }}%</td></tr>
            @endforeach
            </tbody></table></div>
        @endif
    </section>

    <section class="gm-panel">
        <div class="gm-section"><div><h4>{{ __('Predictive and adaptive signals') }}</h4><div class="gm-mini">{{ __('Focus on the strongest risk and learning signals first.') }}</div></div></div>
        <div class="gm-stack">
            <div class="gm-box"><strong>{{ __('High churn-risk customers') }}</strong>
                <div class="gm-stack mt-2">
                    <div class="d-flex justify-content-between gap-3"><span>{{ __('At-risk customers') }}</span><strong>{{ (int) ($predictiveSummary['at_risk_customers'] ?? 0) }}</strong></div>
                    <div class="d-flex justify-content-between gap-3"><span>{{ __('Customers ready for win-back') }}</span><strong>{{ (int) ($predictiveSummary['winback_ready'] ?? 0) }}</strong></div>
                    <div class="d-flex justify-content-between gap-3"><span>{{ __('Customers scored') }}</span><strong>{{ (int) ($predictiveSummary['customers_scored'] ?? 0) }}</strong></div>
                </div>
            </div>
            <div class="gm-box"><strong>{{ __('Adaptive learning rows') }}</strong>
                @if($adaptiveLearningRows->isEmpty())
                    <div class="gm-help mt-2">{{ __('No adaptive learning rows yet.') }}</div>
                @else
                    <div class="gm-stack mt-2">@foreach($adaptiveLearningRows->take(5) as $row)<div class="d-flex justify-content-between gap-3"><span>{{ $row['name'] ?? $row['label'] ?? __('Row') }}</span><strong>{{ number_format((float) ($row['score'] ?? $row['value'] ?? 0), 2) }}</strong></div>@endforeach</div>
                @endif
            </div>
        </div>
    </section>
</div>
@endsection
