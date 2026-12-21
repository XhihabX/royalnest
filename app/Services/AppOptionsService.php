<?php

namespace App\Services;

use App\Models\BusinessSetting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AppOptionsService
{
    public const ALLOWED_GROUPS = [
        'staff_roles',
        'staff_departments',
        'staff_shifts',
        'expense_categories',
        'supplier_categories',
        'wastage_reasons',
        'measurement_units',
    ];

    /**
     * Default customizable lists used until modified by the restaurant owner.
     *
     * @return array<string, mixed>
     */
    public function defaults(): array
    {
        return [
            'staff_roles' => [
                'বাবুর্চি',
                'বাবুর্চির হেল্পার',
                'রুটির কারিগর',
                'রুটির হেল্পার',
                'পরোটার কারিগর',
                'পরোটার হেল্পার',
                'হান্ডিওয়ালা',
                'গ্লাস বয়',
                'প্লেট বয়',
                'পার্সেল বয়',
                'ওয়েটার',
                'ক্লিনার',
                'কারিগর',
                'হেল্পার',
                'ক্যাশিয়ার',
                'ম্যানেজার',
            ],
            'staff_departments' => [
                ['value' => 'kitchen', 'label' => 'কিচেন / রান্নাঘর', 'icon' => '🍳'],
                ['value' => 'service', 'label' => 'সার্ভিস / ওয়েটার', 'icon' => '🛎️'],
                ['value' => 'cleaning', 'label' => 'ক্লিনিং', 'icon' => '🧹'],
                ['value' => 'cashier', 'label' => 'ক্যাশ কাউন্টার', 'icon' => '💵'],
                ['value' => 'management', 'label' => 'ম্যানেজমেন্ট', 'icon' => '👔'],
            ],
            'staff_shifts' => [
                ['value' => 'morning', 'label' => 'সকাল', 'time' => '08:00 - 16:00'],
                ['value' => 'evening', 'label' => 'বিকাল / রাত', 'time' => '16:00 - 00:00'],
                ['value' => 'full_day', 'label' => 'পুরো দিন', 'time' => 'Full Day'],
            ],
            'expense_categories' => [
                ['value' => 'electricity', 'label' => 'বিদ্যুৎ বিল'],
                ['value' => 'gas', 'label' => 'গ্যাস বিল'],
                ['value' => 'water', 'label' => 'পানির বিল'],
                ['value' => 'rent', 'label' => 'দোকান ভাড়া'],
                ['value' => 'transport', 'label' => 'যাতায়াত / ভাড়া'],
                ['value' => 'repairs', 'label' => 'মেরামত / ঠিকঠাক'],
                ['value' => 'cleaning', 'label' => 'ক্লিনিং খরচ'],
                ['value' => 'marketing', 'label' => 'প্রচার / মার্কেটিং'],
                ['value' => 'other', 'label' => 'অন্যান্য খরচ'],
            ],
            'supplier_categories' => [
                'মুদি বাজার',
                'হলুদ-মরিচ ও মসলা',
                'কাঁচাবাজার',
                'মাংস ও মুরগি',
                'মাছ',
                'দুধ ও বেকারি',
                'গ্যাস ও জ্বালানি',
                'প্যাকেজিং ও টিস্যু',
                'অন্যান্য',
            ],
            'wastage_reasons' => [
                ['value' => 'spoiled', 'label' => 'পচে নষ্ট হয়েছে'],
                ['value' => 'expired', 'label' => 'ডেট শেষ'],
                ['value' => 'burnt', 'label' => 'রান্নায় পুড়ে গেছে'],
                ['value' => 'accidental_loss', 'label' => 'পড়ে নষ্ট হয়েছে'],
                ['value' => 'other', 'label' => 'অন্য কারণ'],
            ],
            'measurement_units' => [
                'kg',
                'g',
                'L',
                'ml',
                'pcs',
                'sack',
                'box',
                'packet',
                'dozen',
                'bottle',
            ],
        ];
    }

    public const CACHE_KEY = 'rn_app_options_v1';

    /**
     * Get all dynamic customizable options merged with sensible defaults.
     *
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return Cache::remember(self::CACHE_KEY, 3600, function (): array {
            $defaults = $this->defaults();
            $savedMap = BusinessSetting::where('group', 'options')
                ->pluck('value', 'key')
                ->all();

            $result = [];
            foreach ($defaults as $key => $defaultValue) {
                $saved = $savedMap["options.{$key}"] ?? null;
                $result[$key] = is_array($saved) && count($saved) > 0 ? $saved : $defaultValue;
            }

            return $result;
        });
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Replace a full option list.
     *
     * @param  array<int, mixed>  $items
     * @return array<int, mixed>
     */
    public function updateGroup(string $group, array $items): array
    {
        $normalized = $this->normalizeItems($group, $items);

        BusinessSetting::set(
            key: "options.{$group}",
            value: $normalized,
            group: 'options',
            description: "Custom {$group} options"
        );

        $this->forgetCache();

        return $normalized;
    }

    /**
     * Add a single new custom item to any option group (inline quick-add).
     *
     * @return array<int, mixed>
     */
    public function addItem(string $group, string $label, ?string $value = null, ?string $extra = null): array
    {
        $all = $this->all();
        $items = $all[$group] ?? [];
        $cleanLabel = trim($label);

        if ($cleanLabel === '') {
            return $items;
        }

        if ($this->isSimpleList($group)) {
            if (! in_array($cleanLabel, $items, true)) {
                $items[] = $cleanLabel;
            }
        } else {
            $slug = trim((string) ($value ?: Str::slug($cleanLabel, '_')));
            if ($slug === '') {
                $slug = 'custom_'.substr(md5($cleanLabel), 0, 8);
            }

            $exists = false;
            foreach ($items as $existing) {
                if (($existing['value'] ?? '') === $slug || ($existing['label'] ?? '') === $cleanLabel) {
                    $exists = true;
                    break;
                }
            }

            if (! $exists) {
                $entry = [
                    'value' => $slug,
                    'label' => $cleanLabel,
                ];
                if ($group === 'staff_departments') {
                    $entry['icon'] = $extra ?: '🏷️';
                } elseif ($group === 'staff_shifts') {
                    $entry['time'] = $extra ?: 'Custom';
                }
                $items[] = $entry;
            }
        }

        return $this->updateGroup($group, $items);
    }

    /**
     * Remove an item by value or label.
     *
     * @return array<int, mixed>
     */
    public function removeItem(string $group, string $identifier): array
    {
        $all = $this->all();
        $items = $all[$group] ?? [];

        if ($this->isSimpleList($group)) {
            $items = array_values(array_filter($items, fn ($item) => (string) $item !== $identifier));
        } else {
            $items = array_values(array_filter($items, fn ($item) => ($item['value'] ?? '') !== $identifier && ($item['label'] ?? '') !== $identifier));
        }

        return $this->updateGroup($group, $items);
    }

    protected function isSimpleList(string $group): bool
    {
        return in_array($group, ['staff_roles', 'supplier_categories', 'measurement_units'], true);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, mixed>
     */
    protected function normalizeItems(string $group, array $items): array
    {
        if ($this->isSimpleList($group)) {
            $clean = [];
            foreach ($items as $item) {
                $str = is_array($item) ? trim((string) ($item['label'] ?? $item['value'] ?? '')) : trim((string) $item);
                if ($str !== '' && ! in_array($str, $clean, true)) {
                    $clean[] = $str;
                }
            }

            return $clean;
        }

        $clean = [];
        $seen = [];
        foreach ($items as $item) {
            if (is_string($item)) {
                $label = trim($item);
                $val = Str::slug($label, '_') ?: 'custom_'.substr(md5($label), 0, 8);
                $extra = null;
            } else {
                $label = trim((string) ($item['label'] ?? ''));
                $val = trim((string) ($item['value'] ?? '')) ?: (Str::slug($label, '_') ?: 'custom_'.substr(md5($label), 0, 8));
                $extra = $item['icon'] ?? $item['time'] ?? null;
            }

            if ($label === '' || in_array($val, $seen, true)) {
                continue;
            }

            $seen[] = $val;
            $entry = ['value' => $val, 'label' => $label];
            if ($group === 'staff_departments') {
                $entry['icon'] = $extra ?: '🏷️';
            } elseif ($group === 'staff_shifts') {
                $entry['time'] = $extra ?: 'Custom';
            }
            $clean[] = $entry;
        }

        return $clean;
    }
}
