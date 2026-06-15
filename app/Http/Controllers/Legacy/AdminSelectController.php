<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Country;
use App\Models\Customer;
use App\Models\MdcProject;
use App\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AdminSelectController extends Controller
{
    public function countrySelect(Request $request)
    {
        return $this->select($request, Country::class, null, null, ['code', 'name'], 'name');
    }

    public function companySelect(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminController::companySelect invalid role='.$user->super_role);
            abort(401);
        }

        return $this->select($request, Company::class);
    }

    public function customerSelect(Request $request)
    {
        return $this->select($request, Customer::class);
    }

    public function siteSelect(Request $request)
    {
        $user = Auth::user();
        if (! $user->isSuperAdmin()) {
            Log::error('AdminController::siteSelect invalid role='.$user->super_role);
            abort(401);
        }

        return $this->select($request, Site::class);
    }

    public function projectSelect(Request $request)
    {
        return $this->select($request, MdcProject::class, null, null, ['id', 'po_number'], true);
    }

    private function select(Request $request, $model, $parent_field = null, $parent_field_id = null, $select = ['id', 'name'], $response = true)
    {
        if ($request->id) {
            $result = $model::find($request->id);
            if ($result) {
                $res = [];
                foreach ($select as $field) {
                    $res[$field] = $result->$field;
                }
                if ($response) {
                    return response()->json($res);
                } else {
                    return $res;
                }
            } else {
                if ($response) {
                    return response()->json([]);
                } else {
                    return [];
                }
            }
        }
        $search = trim($request->search);
        $query = $model::where($select[1] ?? 'name', 'LIKE', '%'.$search.'%')->select($select);

        if ($request->ids) {
            $ids = explode(',', $request->ids);
            if ($model == Country::class) {
                $query->whereIn('code', $ids);
            } else {
                $query->whereIn('id', $ids);
            }
            $query->select($select);
        }

        if ($parent_field) {
            if (is_array($parent_field_id)) {
                $query->whereIn($parent_field, $parent_field_id);
            } else {
                $query->where($parent_field, $parent_field_id);
            }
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
                if ($field == 'photo') {
                    $res[$field] = $result->image();
                } else {
                    $res[$field] = $result->$field;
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
