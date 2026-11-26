@php
    $statusLabels = [
        'pending_review' => __('Pending review'),
        'ai_verified' => __('AI verified'),
        'acknowledged' => __('Acknowledged'),
        'in_progress' => __('In progress'),
        'resolved' => __('Resolved'),
        'rejected' => __('Rejected'),
        'flagged' => __('Flagged'),
    ];
    $label = $statusLabels[$status] ?? ucfirst(str_replace('_', ' ', $status));
@endphp
<span class="pill pill-{{ $status }}">{{ $label }}</span>
