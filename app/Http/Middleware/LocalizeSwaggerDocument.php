<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Localizes the human-readable fields of the OpenAPI document for the current locale.
 * Paths, operationIds, schemas, properties, and technical values remain
 * stable to avoid breaking clients or API examples.
 */
final class LocalizeSwaggerDocument
{
    /** @var list<string> */
    private const TRANSLATABLE_FIELDS = [
        'title',
        'summary',
        'description',
    ];

    /** @var array<string, string> Human-readable OpenAPI spec strings → translation key */
    private const SOURCE_KEYS = [
        'Fault Management API' => 'common.api_fault_management',
        'OpenAPI documentation for the ticket, equipment, audit, and reporting management application.' => 'tickets.openapi_documentation_of_the_ticket_equipment_audit_and_repo',
        'Main API Server' => 'common.api_main_server',
        'Custom header-based authentication token' => 'auth.custom_header_based_authentication_token',
        'JWT token based authentication' => 'auth.jwt_token_based_authentication',
        'Parts catalogue, suppliers, stock movements, dashboard and reports' => 'stock.parts_catalog_suppliers_stock_movements_dashboard_and_report',
        'Administrative management of parts, suppliers, VAT rates, categories and maintenance plans' => 'stock.administrative_management_of_parts_suppliers_vat_rates_categ',
    ];

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! str_ends_with($request->path(), 'docs/openapi-json')) {
            return $response;
        }

        $content = $response->getContent();
        $document = $content !== false ? json_decode($content, true) : null;

        if (is_array($document)) {
            $this->translateFields($document);
            $encoded = json_encode($document, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            if (is_string($encoded)) {
                $response->setContent($encoded);
                $response->headers->set('Content-Type', 'application/json');
            }
        }

        return $response;
    }

    /** @param array<string|int, mixed> $node */
    private function translateFields(array &$node): void
    {
        foreach ($node as $key => &$value) {
            if (is_array($value)) {
                $this->translateFields($value);

                continue;
            }

            if (is_string($value) && in_array((string) $key, self::TRANSLATABLE_FIELDS, true)) {
                $translationKey = self::SOURCE_KEYS[$value] ?? null;
                $value = $translationKey !== null ? __($translationKey) : $value;
            }
        }
    }
}
