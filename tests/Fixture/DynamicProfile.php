<?php

declare(strict_types=1);

namespace KaririCode\PropertyInspector\Tests\Fixture;

/**
 * A fixture that permits dynamic properties but also has declared state.
 *
 * @property string $note Optional dynamic fixture state.
 */
#[\AllowDynamicProperties]
final class DynamicProfile
{
    public function __construct(public string $name) {}
}
