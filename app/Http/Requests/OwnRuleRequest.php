<?php

namespace App\Http\Requests;

use App\Enums\Channel;
use App\Enums\Page;
use App\Models\User;
use App\Services\Automation\OwnRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** A rule the agency makes itself. Every part only takes the fields that it needs. */
class OwnRuleRequest extends FormRequest
{
    private const MOST_PARTS = 3;

    public function rules(): array
    {
        $about = $this->input('about') === 'campaign' ? 'campaign' : 'lead';
        $rules = [
            'about' => ['required', Rule::in(array_keys(OwnRules::ABOUT))],
            'if' => ['required', 'array', 'list', 'max:'.self::MOST_PARTS], 'if.*.is' => ['required', 'distinct', Rule::in(array_keys(OwnRules::WHEN[$about]))],
            'then' => ['required', 'array', 'list', 'max:'.self::MOST_PARTS], 'then.*.do' => ['required', 'distinct', Rule::in(array_keys(OwnRules::steps($about)))],
        ];
        foreach (['if' => ['is', OwnRules::WHEN[$about]], 'then' => ['do', OwnRules::THEN[$about]]] as $part => [$name, $sentences]) {
            foreach (is_array($this->input($part)) ? $this->input($part) : [] as $i => $row) {
                $kind = is_array($row) && is_string($row[$name] ?? null) ? $row[$name] : '';
                foreach (OwnRules::needs($sentences[$kind] ?? '') as $field) {
                    $rules["{$part}.{$i}.{$field}"] = ['required', ...$this->rulesFor($field)];
                }
            }
        }

        return $rules;
    }

    /** @return array<int, \Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $does = array_column(is_array($this->input('then')) ? $this->input('then') : [], 'do');
            if (count(array_intersect($does, ['pause', 'raise', 'lower'])) > 1) {
                $validator->errors()->add('then', 'Choose one of pausing it, raising it and lowering it.');
            }
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $page = $this->input('about') === 'campaign' ? Page::Marketing : Page::Leads;
            foreach ($this->input('then') as $i => $step) {
                if (isset($step['person']) && ! User::query()->findOrFail($step['person'])->canOpen($page)) {
                    $validator->errors()->add("then.{$i}.person", "This person can't open {$page->label()}.");
                }
            }
        }];
    }

    public function messages(): array
    {
        return [
            'if.required' => 'Choose what has to happen.', 'then.required' => 'Choose what TravelSetu does then.', 'if.*.is.distinct' => 'This one is in the rule twice.', 'then.*.do.distinct' => 'This one is in the rule twice.', 'then.*.do.in' => 'This step is not part of your plan.',
            'if.*.*.required' => 'Fill this in.', 'then.*.*.required' => 'Fill this in.', '*.*.*.min' => 'Type a number above zero.', '*.*.*.max' => 'This is too much.', '*.*.*.exists' => 'Choose one from the list.',
        ];
    }

    /** @return array{about: string, if: array<int, array<string, mixed>>, then: array<int, array<string, mixed>>} */
    public function config(): array
    {
        $data = $this->validated();
        // Words and places are kept as "one, two", without gaps.
        foreach ($data['if'] as &$row) {
            foreach (array_intersect(['words', 'place'], array_keys($row)) as $field) {
                $row[$field] = collect(array_map(trim(...), explode(',', $row[$field])))->filter()->unique()->implode(', ');
            }
        }

        return ['about' => $data['about'], 'if' => $data['if'], 'then' => $data['then']];
    }

    private function rulesFor(string $field): array
    {
        return match ($field) {
            'words', 'place' => ['string', 'max:200', 'regex:/[\p{L}\p{N}]/u'],
            'label' => ['string', 'max:30'],
            'text' => ['string', 'max:600'],
            'amount' => ['numeric', 'min:1', 'max:99999999'],
            'count' => ['integer', 'min:1', 'max:10000'],
            'days' => ['integer', 'min:1', 'max:365'],
            'percent' => ['integer', 'min:1', 'max:90'],
            'person' => ['integer', Rule::exists('users', 'id')->where('agency_id', agency()->id)->where('is_active', true)],
            'campaign' => ['integer', Rule::exists('campaigns', 'id')->whereNull('deleted_at')],
            'channel' => [Rule::enum(Channel::class)],
        };
    }
}
