<?php

namespace App\Support\Seo;

use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;

/**
 * The one address a page is indexed under.
 *
 * Two things make more than one address serve the same page here, and a
 * crawler counts each as a copy:
 *
 * - **Hosts.** The app answers on vikyplus.ir, www.vikyplus.ir and the Liara
 *   address alike. `storefront.seo.canonical_root` names the one to index, and
 *   every central page points there whichever host it was asked on. A
 *   franchise is left on its own host and path — it may have a domain of its
 *   own (`branch_domains`), and its prices are its own page, not a copy.
 * - **Query strings.** Sorting, price boxes and size ticks re-order or narrow
 *   one listing; they are not pages of their own. Only what a caller names in
 *   `$keep` survives, and `page=1` is the page without it.
 *
 * This deliberately does not redirect. Moving a host with a 301 is the right
 * end state, but the payment gateways' callbacks are built from the host a
 * shopper is on, and a redirect in front of a POST loses its body; a canonical
 * tag gets the indexing benefit with none of that risk.
 */
class Canonical
{
    /** Rewrite an absolute URL onto the indexed host. */
    public static function url(string $url): string
    {
        $root = rtrim((string) config('storefront.seo.canonical_root'), '/');

        if ($root === '') {
            return $url;
        }

        $tenant = app(TenantContext::class);

        if ($tenant->has() && ! $tenant->isCentral()) {
            return $url;
        }

        return (string) preg_replace('~^https?://[^/]+~i', $root, $url, 1);
    }

    /**
     * The canonical address of the page this request is for.
     *
     * @param  list<string>  $keep  query parameters that make a different page
     */
    public static function forRequest(Request $request, array $keep = ['page']): string
    {
        $query = [];

        foreach ($keep as $name) {
            $value = $request->query($name);

            if (is_string($value) && $value !== '' && ! ($name === 'page' && (int) $value <= 1)) {
                $query[$name] = $value;
            }
        }

        $url = $request->url().($query === [] ? '' : '?'.http_build_query($query));

        return self::url($url);
    }
}
