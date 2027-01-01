<?php

namespace App\Enums;

/** The scientific values of a metal. Each one is kept with its source (table metal_values). */
enum MetalField: string
{
    case AtomicNumber = 'atomic_number';
    case CasNumber = 'cas_number';
    case AtomicWeight = 'atomic_weight';
    case Role = 'role';
    case NaturalSources = 'natural_sources';
    case IndustrialSources = 'industrial_sources';
    case HealthEffects = 'health_effects';
    case IarcGroup = 'iarc_group';

    /** What the role can be. A missing row means that nobody has confirmed it. */
    public const ROLES = ['essential' => 'Essential', 'not_known' => 'Not known to be essential'];

    /** From strongest evidence to none; the words are those of the IARC Monographs. */
    public const IARC_GROUPS = ['1' => 'Carcinogenic to humans', '2A' => 'Probably carcinogenic to humans', '2B' => 'Possibly carcinogenic to humans', '3' => 'Not classifiable as to its carcinogenicity to humans'];

    public function label(): string
    {
        return match ($this) {
            self::AtomicNumber => 'Atomic number',
            self::CasNumber => 'CAS number',
            self::AtomicWeight => 'Atomic weight',
            self::Role => 'Role',
            self::NaturalSources => 'Natural sources',
            self::IndustrialSources => 'Industrial sources',
            self::HealthEffects => 'Health effects',
            self::IarcGroup => 'IARC group',
        };
    }

    public function unit(): ?string
    {
        return $this === self::AtomicWeight ? 'g/mol' : null;
    }
}
