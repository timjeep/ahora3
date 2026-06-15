<?php

namespace App\Http\Controllers;

abstract class Controller
{
    protected function orderBy($query, $request)
    {
        if ($request->sortBy) {
            $query->orderBy($request->sortBy, $request->sortOrder ?? 'asc');
        }
        if ($request->page) {
            $query->offset(intval($request->page - 1) * intval($request->perPage));
        }
        if ($request->perPage) {
            $query->limit(intval($request->perPage));
        }
    }

    protected function paginate($query, $request, $total, $filtered)
    {
        $perPage = (int) $request->input('per_page', 20);

        return [
            'total' => $total,
            'filtered' => $filtered,
            'current_page' => (int) $request->input('page', 1),
            'per_page' => $perPage,
            'last_page' => (int) ceil($filtered / max(1, $perPage)),
        ];
    }
}
