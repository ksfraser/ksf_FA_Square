<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\DTO;

/**
 * Data Transfer Object for import form request data.
 * 
 * Encapsulates all form fields from the Import Staging page,
 * providing type safety and a clean interface for business logic.
 * Replaces direct $_POST access in import.php.
 * 
 * @UML Note: Class diagram in ProjectDocs/UML.md
 * @BABOK Related: Requirements analysis, Solution evaluation
 */
class ImportRequest
{
    /**
     * @var string Action: 'stage', 'process', 'save_edit', 'delete', or ''
     */
    private string $action = '';

    /**
     * @var int Destination customer/debtor number
     */
    private int $destCust = 0;

    /**
     * @var string Start date in Y-m-d format (HTML date input)
     */
    private string $fromDate = '';

    /**
     * @var string End date in Y-m-d format (HTML date input)
     */
    private string $toDate = '';

    /**
     * @var bool Trial run mode
     */
    private bool $trialRun = false;

    /**
     * @var string Adjustment item stock ID
     */
    private string $adjustmentItem = '';

    /**
     * @var string Tips item stock ID
     */
    private string $tipsItem = '';

    /**
     * @var string Location filter (Square location ID or '')
     */
    private string $locationFilter = '';

    /**
     * @var int Edit record ID (for edit actions)
     */
    private int $editId = 0;

    /**
     * @var string Edit form customer name
     */
    private string $editCustomerName = '';

    /**
     * @var float Edit form total collected
     */
    private float $editTotalCollected = 0.0;

    /**
     * @var float Edit form tax amount
     */
    private float $editTax = 0.0;

    /**
     * @var float Edit form tip amount
     */
    private float $editTip = 0.0;

    /**
     * @var float Edit form discount amount
     */
    private float $editDiscounts = 0.0;

    /**
     * @var int[] Processing IDs (for batch process actions)
     */
    private array $processIds = [];

    /**
     * @var int Branch code for processing
     */
    private int $branchCode = 0;

    public function __construct(
        string $action = '',
        int $destCust = 0,
        string $fromDate = '',
        string $toDate = '',
        bool $trialRun = false,
        string $adjustmentItem = '',
        string $tipsItem = '',
        string $locationFilter = '',
        int $editId = 0,
        string $editCustomerName = '',
        float $editTotalCollected = 0.0,
        float $editTax = 0.0,
        float $editTip = 0.0,
        float $editDiscounts = 0.0,
        array $processIds = [],
        int $branchCode = 0
    ) {
        $this->action = $action;
        $this->destCust = $destCust;
        $this->fromDate = $fromDate;
        $this->toDate = $toDate;
        $this->trialRun = $trialRun;
        $this->adjustmentItem = $adjustmentItem;
        $this->tipsItem = $tipsItem;
        $this->locationFilter = $locationFilter;
        $this->editId = $editId;
        $this->editCustomerName = $editCustomerName;
        $this->editTotalCollected = $editTotalCollected;
        $this->editTax = $editTax;
        $this->editTip = $editTip;
        $this->editDiscounts = $editDiscounts;
        $this->processIds = $processIds;
        $this->branchCode = $branchCode;
    }

    /**
     * Creates an ImportRequest from an array of data (e.g., $_POST).
     *
     * @param array $data Array of input data
     * @return self
     */
    public static function fromArray(array $data): self
    {
        return new self(
            $data['action'] ?? '',
            isset($data['destCust']) ? (int)$data['destCust'] : 0,
            $data['from_date'] ?? '',
            $data['to_date'] ?? '',
            isset($data['trial_run']) ? (bool)$data['trial_run'] : false,
            $data['adjustment'] ?? '',
            $data['tips'] ?? '',
            $data['location_id'] ?? '',
            isset($data['edit_id']) ? (int)$data['edit_id'] : 0,
            $data['edit_customer_name'] ?? '',
            isset($data['edit_total_collected']) ? (float)$data['edit_total_collected'] : 0.0,
            isset($data['edit_tax']) ? (float)$data['edit_tax'] : 0.0,
            isset($data['edit_tip']) ? (float)$data['edit_tip'] : 0.0,
            isset($data['edit_discounts']) ? (float)$data['edit_discounts'] : 0.0,
            isset($data['process_ids']) ? array_map('intval', $data['process_ids']) : [],
            isset($data['branch_code']) ? (int)$data['branch_code'] : 0
        );
    }

    /**
     * Creates an ImportRequest from the $_POST superglobal.
     *
     * @return self
     */
    public static function fromPost(): self
    {
        return self::fromArray($_POST);
    }

    /**
     * Converts the DTO back to an array.
     *
     * @return array
     */
    public function toArray(): array
    {
        return [
            'action' => $this->action,
            'destCust' => $this->destCust,
            'from_date' => $this->fromDate,
            'to_date' => $this->toDate,
            'trial_run' => $this->trialRun ? 1 : 0,
            'adjustment' => $this->adjustmentItem,
            'tips' => $this->tipsItem,
            'location_id' => $this->locationFilter,
            'edit_id' => $this->editId,
            'edit_customer_name' => $this->editCustomerName,
            'edit_total_collected' => $this->editTotalCollected,
            'edit_tax' => $this->editTax,
            'edit_tip' => $this->editTip,
            'edit_discounts' => $this->editDiscounts,
            'process_ids' => $this->processIds,
            'branch_code' => $this->branchCode,
        ];
    }

    /**
     * Returns the action type based on form submission.
     * Detects which action button was pressed.
     *
     * @return string One of: 'stage', 'process', 'save_edit', 'delete', or ''
     */
    public function getAction(): string
    {
        if ($this->action !== '') {
            return $this->action;
        }
        return '';
    }

    public function getDestCust(): int
    {
        return $this->destCust;
    }

    public function getFromDate(): string
    {
        return $this->fromDate;
    }

    public function getToDate(): string
    {
        return $this->toDate;
    }

    public function isTrialRun(): bool
    {
        return $this->trialRun;
    }

    public function getAdjustmentItem(): string
    {
        return $this->adjustmentItem;
    }

    public function getTipsItem(): string
    {
        return $this->tipsItem;
    }

    public function getLocationFilter(): string
    {
        return $this->locationFilter;
    }

    public function getEditId(): int
    {
        return $this->editId;
    }

    public function getEditCustomerName(): string
    {
        return $this->editCustomerName;
    }

    public function getEditTotalCollected(): float
    {
        return $this->editTotalCollected;
    }

    public function getEditTax(): float
    {
        return $this->editTax;
    }

    public function getEditTip(): float
    {
        return $this->editTip;
    }

    public function getEditDiscounts(): float
    {
        return $this->editDiscounts;
    }

    public function getProcessIds(): array
    {
        return $this->processIds;
    }

    public function getBranchCode(): int
    {
        return $this->branchCode;
    }

    /**
     * Validates the import request parameters.
     *
     * @return array Validation result with 'valid' flag and 'error' message
     */
    public function validate(): array
    {
        if ($this->destCust <= 0) {
            return ['valid' => false, 'error' => _("Please select a destination customer.")];
        }

        if ($this->fromDate === '' || $this->toDate === '') {
            return ['valid' => false, 'error' => _("Please select a date range.")];
        }

        return ['valid' => true, 'error' => ''];
    }
}
