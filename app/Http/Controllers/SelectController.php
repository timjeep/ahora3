<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contractor;
use App\Models\Country;
use App\Models\Site;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SelectController extends Controller
{
    public function contractorSelect(Request $request)
    {
        return $this->select($request, Contractor::class);
    }

    public function clientSelect(Request $request)
    {
        return $this->select($request, Client::class);
    }

    public function userSelect(Request $request)
    {
        return $this->select($request, User::class);
    }

    public function siteSearch(Request $request)
    {
        $site_ids = explode(',', $request->ids);
        $sites = Site::whereIn('id', $site_ids)->get()->map(function ($site) {
            return ['id' => $site->id, 'name' => $site->name];
        });

        return response()->json($sites);
    }

    public function countrySelect(Request $request)
    {
        return $this->select($request, Country::class, null, null, ['code', 'name'], 'name');
    }

    public function siteSelect(Request $request)
    {
        return $this->select($request, Site::class);
    }

    /**
     * Select endpoint that searches by translated names (lang files), not DB.
     * Used for problem_types and roof_types to support i18n and eventual name column removal.
     */
    private function translatedSelect(Request $request, string $modelClass): JsonResponse
    {
        $modelable = $request->user()->currentRoleable;
        if (! $modelable) {
            abort(404);
        }

        $query = $modelClass::query()->select('id');

        if ($request->ids) {
            $ids = explode(',', $request->ids);
            $query->whereIn('id', $ids);
        }

        if (isset($request->not)) {
            $not = explode(',', $request->not);
            $query->whereNotIn('id', $not);
        }

        $results = $query->limit(500)->get();

        $search = trim($request->search ?? '');
        if ($search !== '') {
            $searchLower = mb_strtolower($search);
            $results = $results->filter(function ($model) use ($searchLower) {
                return str_contains(mb_strtolower($model->name), $searchLower);
            })->values();
        }

        $json = $results->take(100)->map(fn ($model) => [
            'id' => $model->id,
            'name' => $model->name,
        ])->values()->all();

        return response()->json($json);
    }

    private function select(Request $request, string $model, $parent_field = null, $parent_field_id = null, $select = ['id', 'name'], $search_field = 'name', $with = null, $response = true)
    {
        $search = trim($request->search);

        if (in_array($model, [Country::class, Site::class, User::class, Contractor::class, Client::class])) {
            $query = $model::query();
        } else {
            $modelable = $request->user()->currentRoleable;
            if (! $modelable) {
                abort(404);
            }
            $query = $model::where(function ($q) use ($modelable, $model) {
                $field = strtolower(basename($model)).'_id';
                $q->whereNull($field)
                    ->orWhere($field, $modelable->id);
            });
        }
        if ($request->ids) {
            $ids = explode(',', $request->ids);
            if ($model == Country::class) {
                $query->whereIn('code', $ids);
            } else {
                $query->whereIn('id', $ids);
            }
            $query->select($select);
        }
        if ($search) {
            $query->where($search_field, 'LIKE', '%'.$search.'%')->select($select);
        }

        if ($parent_field) {
            if (is_array($parent_field_id)) {
                $query->whereIn($parent_field, $parent_field_id);
            } else {
                $query->where($parent_field, $parent_field_id);
            }
        }
        if ($with) {
            $query->with($with);
        }

        if (isset($request->not)) {
            $not = explode(',', $request->not);
            $query->whereNotIn('id', $not);
        }
        $results = $query->limit(100)->get();

        $json = [];
        foreach ($results as $result) {
            $res = [];
            foreach ($select as $field) {
                if ($field == 'thumbnail') {
                    $res[$field] = $result->thumbnail();
                } else {
                    $res[$field] = $result->$field;
                }
            }
            // Include eager-loaded relationships if they exist
            if ($with) {
                foreach ($with as $relation) {
                    if ($result->relationLoaded($relation)) {
                        $res[$relation] = $result->$relation;
                    }
                }
            }
            $json[] = $res;
        }
        if ($response) {
            return response()->json($json);
        } else {
            return $json;
        }
    }
}
