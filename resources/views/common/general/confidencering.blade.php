<?php
/**
 * A small ring filled to $count / $total, coloured by confidence band. $label is the full wording of the
 * ratio; it is the tooltip and the screen reader text, so the ring itself carries no information on its own.
 *
 * @var int    $count
 * @var int    $total
 * @var string $label
 */

$percentage = $total > 0 ? (int)round(min(max($count / $total, 0), 1) * 100) : 0;

$band = match (true) {
    $percentage >= 80 => 'high',
    $percentage >= 50 => 'medium',
    default           => 'low',
};
?>
<span class="confidence_ring confidence_ring--{{ $band }}"
      data-bs-toggle="tooltip" data-bs-placement="top" title="{{ $label }}">
    <svg class="confidence_ring_svg" viewBox="0 0 20 20" width="16" height="16" aria-hidden="true" focusable="false">
        <circle class="confidence_ring_track" cx="10" cy="10" r="8" pathLength="100"></circle>
        <circle class="confidence_ring_fill" cx="10" cy="10" r="8" pathLength="100"
                stroke-dasharray="{{ $percentage }} 100" transform="rotate(-90 10 10)"></circle>
    </svg>
    <span class="visually-hidden">{{ $label }}</span>
</span>
