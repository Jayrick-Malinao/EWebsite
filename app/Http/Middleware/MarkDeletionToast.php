<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class MarkDeletionToast
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (
            $request->isMethod('DELETE')
            && $response->isRedirection()
            && in_array('success', $request->session()->get('_flash.new', []), true)
        ) {
            $request->session()->flash('toast_delete', true);
        }

        return $response;
    }
}
