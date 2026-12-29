<?php

namespace App\Support\Samples;

/** Choices of the sample form that are only words. */
final class SampleLists
{
    public const CONTAINERS = ['hdpe_bottle', 'ldpe_bottle', 'pp_bottle', 'ptfe_bottle', 'glass_bottle', 'amber_glass_bottle', 'glass_jar', 'plastic_bag', 'core_liner', 'other'];

    public const UNITS = ['mL', 'L', 'g', 'kg'];

    public const CONDITIONS = ['good', 'leaking', 'broken', 'contaminated'];

    public const PRESERVATIONS = ['none', 'cooled', 'frozen', 'acidified', 'air_dried', 'other'];

    public const FILTERED_WHERE = ['field', 'laboratory'];

    public const MAX_CONTAINERS = 20;
}
