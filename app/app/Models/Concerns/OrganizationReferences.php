<?php

namespace App\Models\Concerns;

use App\Models;
use Illuminate\Database\Eloquent\Model;

class OrganizationReferences
{
    private const COLUMNS = [
        'category_id' => Models\Category::class,
        'category_budget_id' => Models\CategoryBudget::class,
        'category_budget_supplier_id' => Models\CategoryBudgetSupplier::class,
        'checkbox_id' => Models\Checklist::class,
        'default_supplier_id' => Models\Supplier::class,
        'event_type_id' => Models\EventType::class,
        'lead_id' => Models\Lead::class,
        'payment_mode_id' => Models\PaymentMode::class,
        'payment_receipt_document_id' => Models\ProjectDocument::class,
        'project_id' => Models\Project::class,
        'project_moodboard_id' => Models\ProjectMoodboard::class,
        'project_seating_plan_id' => Models\ProjectSeatingPlan::class,
        'project_strategic_info_id' => Models\ProjectStrategicInfo::class,
        'proposal_template_id' => Models\ProposalTemplate::class,
        'signed_contract_document_id' => Models\LeadDocument::class,
        'strategic_info_id' => Models\StrategicInfo::class,
        'supplier_id' => Models\Supplier::class,
        'venue_id' => Models\Supplier::class,
    ];

    private const REFERENCES = [
        'categories' => 'default_supplier_id',
        'category_budget_suppliers' => 'project_id category_budget_id category_id supplier_id',
        'category_budgets' => 'project_id category_id',
        'checklists' => 'category_id',
        'guests' => 'project_id',
        'lead_documents' => 'lead_id',
        'lead_follow_ups' => 'lead_id',
        'leads' => 'event_type_id proposal_template_id signed_contract_document_id venue_id',
        'moodboard_studios' => 'project_id lead_id',
        'payments' => 'project_id category_budget_supplier_id payment_mode_id payment_receipt_document_id supplier_id',
        'project_checklist_options' => 'project_id category_budget_id checkbox_id supplier_id',
        'project_documents' => 'project_id category_budget_supplier_id supplier_id',
        'project_events' => 'project_id',
        'project_images' => 'project_id project_moodboard_id supplier_id',
        'project_layout_elements' => 'project_seating_plan_id',
        'project_moodboards' => 'project_id',
        'project_seating_plans' => 'project_id',
        'project_strategic_info_details' => 'project_strategic_info_id',
        'project_strategic_infos' => 'project_id category_id strategic_info_id supplier_id',
        'project_supplier_communications' => 'project_id category_budget_supplier_id supplier_id',
        'project_tables' => 'project_seating_plan_id',
        'project_timeline' => 'project_id supplier_id',
        'projects' => 'lead_id event_type_id venue_id',
        'strategic_infos' => 'category_id',
        'supplier_documents' => 'supplier_id',
        'supplier_images' => 'supplier_id',
        'suppliers' => 'category_id',
    ];

    public static function for(string $table): array
    {
        return isset(self::REFERENCES[$table])
            ? array_intersect_key(self::COLUMNS, array_flip(explode(' ', self::REFERENCES[$table])))
            : [];
    }

    public static function parentOrganization(Model $record, array $references): ?int
    {
        foreach ($references as $column => $class) {
            if ($record->{$column} && ($id = $class::withoutGlobalScopes()->whereKey($record->{$column})->value('organization_id'))) {
                return (int) $id;
            }
        }

        return null;
    }
}
