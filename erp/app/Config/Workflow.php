<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * Installation workflow, stage by stage.
 *
 * A project is created when an invoice is raised. The stages below run in order.
 * When a stage becomes active, everyone in `role` (or the assigned person)
 * gets a notification. Only users with `permission` (or the person assigned to
 * the stage) can complete it.
 */
class Workflow extends BaseConfig
{
    public array $stages = [
        'survey' => [
            'title'      => 'Site Survey & Approval',
            'permission' => 'survey.update',
            'role'       => 'surveyor',
            'icon'       => 'bi-clipboard-check',
        ],
        'application' => [
            'title'      => 'Application Process',
            'permission' => 'eb.update',
            'role'       => 'liaison',
            'icon'       => 'bi-file-earmark-check',
            'option'     => 'projects.eb',
        ],
        'dispatch' => [
            'title'      => 'Material Dispatch',
            'permission' => 'dispatch.manage',
            'role'       => 'store',
            'icon'       => 'bi-box-seam',
        ],
        'delivery' => [
            'title'      => 'Delivery at Site',
            'permission' => 'delivery.update',
            'role'       => 'delivery',
            'icon'       => 'bi-truck',
        ],
        'installation' => [
            'title'      => 'Installation',
            'permission' => 'installation.update',
            'role'       => 'installer',
            'icon'       => 'bi-tools',
        ],
        'dcr' => [
            'title'        => 'DCR & Installation Submission',
            'permission'   => 'eb.update',
            'role'         => 'liaison',
            'icon'         => 'bi-patch-check',
            'subsidy_only' => true,
            'option'       => 'projects.subsidy',
        ],
        'eb_process' => [
            'title'      => 'EB / Net Meter',
            'permission' => 'eb.update',
            'role'       => 'liaison',
            'icon'       => 'bi-lightning-charge',
            'option'     => 'projects.eb',
        ],
        'subsidy' => [
            'title'        => 'Subsidy',
            'permission'   => 'subsidy.update',
            'role'         => 'liaison',
            'icon'         => 'bi-bank',
            'subsidy_only' => true,
            'option'       => 'projects.subsidy',
        ],
    ];

    /**
     * Product-sale projects (B2B customers buying to resell, by default) only have these
     * stages: material dispatch, no survey, application, installation, EB or subsidy follow-up.
     */
    public array $b2bStages = ['dispatch'];

    /** Kind of project made from an invoice ('' = by customer type: B2B → product sale, B2C → installation). */
    public array $projectKinds = [
        ''             => 'Automatic: B2B → dispatch only, B2C → installation',
        'installation' => 'Installation (survey, application, dispatch … EB, subsidy)',
        'product_sale' => 'Product sale / resale (material dispatch only)',
    ];

    /** Where the application of a B2C project is made (Application Process stage). */
    public array $applicationPortals = [
        'pm_surya_ghar' => 'PM Surya Ghar national portal',
        'tnpdcl'        => 'TNPDCL / EB portal',
        'other'         => 'Other',
    ];

    /**
     * EB / net-meter sub-steps, in order (TN Solar Homes portal / TNPDCL).
     * PCR = Project Completion Report: uploaded on the EB portal after
     * installation, using the customer documents collected at confirmation.
     * The commissioning date (last step) starts the AMC.
     */
    public array $ebSteps = [
        'acknowledgement' => 'Application acknowledged / feasibility approved',
        'eb_charges_paid' => 'EB charges paid (needs full invoice payment)',
        'sanction'        => 'Sanction received',
        'pcr_uploaded'    => 'PCR (Project Completion Report) uploaded',
        'inspection'      => 'EB field inspection done',
        'meter_installed' => 'Net meter installed & commissioned (grid connected)',
    ];

    /** Suggested titles for customer document uploads (any title can be typed). */
    public array $documentTitles = [
        'Aadhaar card', 'EB bill', 'Property tax receipt', 'Bank passbook / cancelled cheque',
        'Passport photo', 'PAN card', 'Site photo', 'Signed agreement', 'Ownership proof', 'Other',
    ];

    /** Subsidy status values (PM Surya Ghar portal). */
    public array $subsidyStatuses = [
        'not_applied'  => 'Not applied',
        'applied'      => 'Applied on portal',
        'under_review' => 'Under verification',
        'sanctioned'   => 'Sanctioned',
        'redeemed'     => 'Received by customer',
        'rejected'     => 'Rejected',
        'refunded'     => 'Refunded / reversed',
    ];

    /** Subsidy statuses that complete the stage and close the project. */
    public array $subsidyFinal = ['redeemed', 'rejected', 'refunded'];

    public array $leadStatuses = [
        'new'        => 'New',
        'contacted'  => 'Contacted',
        'follow_up'  => 'Follow-up',
        'interested' => 'Interested',
        'confirmed'  => 'Confirmed (customer)',
        'lost'       => 'Lost',
    ];

    public array $leadSources = [
        'Walk-in', 'Phone call', 'Website', 'Facebook / Instagram', 'IndiaMART',
        'JustDial', 'Google Ads', 'Referral', 'Channel partner', 'Exhibition', 'Other',
    ];
}
