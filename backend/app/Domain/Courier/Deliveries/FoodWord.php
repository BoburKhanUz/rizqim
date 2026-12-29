<?php

namespace App\Domain\Courier\Deliveries;

/**
 * Which food of an order somebody's word is about (DeliveryFoods::toldBy). Handed to a move as the option OPTION, it is what a person
 * decided: the staff know whose food the customer got (StaffIssues, "mark delivered").
 */
final class FoodWord
{
    public const OPTION = 'delivery_food';

    /**
     * @param  int  $food  its number (`deliveries.food_no`); above the row's: it was not on paper yet
     * @param  bool  $othersStays  whoever holds food on paper has another one: it stays with them
     * @param  bool  $writtenOff  this very food was written off as lost
     * @param  bool  $unsure  written off before they said so: found since, or is theirs another one?
     * @param  string|null  $opId  the op it was said in
     */
    public function __construct(
        public readonly int $food,
        public readonly bool $othersStays = false,
        public readonly bool $writtenOff = false,
        public readonly bool $unsure = false,
        public readonly ?string $opId = null,
    ) {}

    public function saidIn(?string $opId): self
    {
        return new self($this->food, $this->othersStays, $this->writtenOff, $this->unsure, $opId);
    }

    /**
     * @param  array<string, mixed>  $options  DeliveryMove::$options
     */
    public static function in(array $options): ?self
    {
        $word = $options[self::OPTION] ?? null;

        return $word instanceof self ? $word : null;
    }
}
