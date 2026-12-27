<?php
declare(strict_types=1);

namespace ksfraser\FrontAccounting\Square\Services;

use Square\SquareClient;
use ksfraser\FrontAccounting\Square\DAO\DebtorsMasterDAO;
use ksfraser\FrontAccounting\Square\DAO\SquareCustomerDAO;
use ksfraser\FrontAccounting\Square\Contracts\CustomerServiceInterface;
use ksfraser\FrontAccounting\Square\Exceptions\CustomerSyncException;
use ksfraser\FrontAccounting\Square\Exceptions\CustomerNotFoundException;
use Square\Models\Customer;
use Square\Models\CreateCustomerRequest;
use Square\Models\UpdateCustomerRequest;
use Square\Models\SearchCustomersRequest;
use Square\Models\CustomerQuery;
use Square\Models\CustomerFilter;
use Square\Models\CustomerTextFilter;
use Square\Models\Address;
use Square\Exceptions\ApiException;

/**
 * Service for managing bi-directional customer synchronization between Square and FrontAccounting.
 * 
 * Handles customer data mapping, synchronization, and matching.
 * 
 * @UML Note: Class diagram in ProjectDocs/UML.md
 * @BABOK Related: FR-04.01 through FR-04.08 - Customer Management
 */
class CustomerService implements CustomerServiceInterface
{
    /**
     * @var SquareClient
     */
    private $client;

    /**
     * @var DebtorsMasterDAO
     */
    private $debtorDao;

    /**
     * @var SquareCustomerDAO
     */
    private $squareCustomerDao;

    /**
     * @var array
     */
    private $emailFieldMapping = [
        'email' => 'email_address',
        'email_address' => 'email_address',
    ];

    /**
     * @var array
     */
    private $phoneFieldMapping = [
        'phone' => 'phone_number',
        'phone_number' => 'phone_number',
        'mobile' => 'phone_number',
    ];

    /**
     * @var array
     */
    private $nameFieldMapping = [
        'first_name' => 'given_name',
        'last_name' => 'family_name',
        'surname' => 'family_name',
        'name' => 'given_name',
        'customer_name' => 'given_name',
    ];

    public function __construct(
        SquareClient $client, 
        DebtorsMasterDAO $debtorDao, 
        SquareCustomerDAO $squareCustomerDao
    ) {
        $this->client = $client;
        $this->debtorDao = $debtorDao;
        $this->squareCustomerDao = $squareCustomerDao;
    }

    /**
     * Syncs a FrontAccounting debtor to Square customer.
     *
     * @param array $debtor Debtor data from FA
     * @return Customer Created/updated Square customer
     * @throws CustomerSyncException If sync fails
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    public function syncCustomerFromFAToSquare(array $debtor): Customer
    {
        $this->validateDebtorData($debtor);

        try {
            $api = $this->client->getCustomersApi();
            
            // Check if customer already exists in Square
            $existingCustomer = $this->findSquareCustomerByEmail($debtor['email'] ?? '');
            
            if ($existingCustomer) {
                // Update existing customer
                return $this->updateSquareCustomer($existingCustomer, $debtor);
            } else {
                // Create new customer
                return $this->createSquareCustomer($debtor);
            }
        } catch (ApiException $e) {
            throw new CustomerSyncException(
                "Square API error syncing customer from FA: " . $e->getMessage()
            );
        }
    }

    /**
     * Syncs a Square customer into FrontAccounting via Import Staging.
     *
     * An existing FA debtor is updated directly. A new customer is NOT written
     * to FA: it is staged through ksf_FA_ImportStagingProcessing, and only ISU
     * (after human review) may create the FA debtor.
     *
     * @param Customer $squareCustomer Square customer data
     * @return array Updated debtor, or a staging reference with status='staged'
     * @throws CustomerSyncException If sync fails
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    public function syncCustomerFromSquareToFA(Customer $squareCustomer): array
    {
        $this->validateSquareCustomerData($squareCustomer);

        try {
            // Check if debtor already exists in FA
            $existingDebtor = $this->findDebtorByEmail($squareCustomer->getEmailAddress());
            
            if ($existingDebtor) {
                // Update existing debtor
                return $this->updateDebtor($existingDebtor, $squareCustomer);
            }

            // New customer: stage for review rather than creating the debtor here.
            return $this->stageCustomerForReview($squareCustomer);
        } catch (CustomerSyncException $e) {
            throw $e;
        } catch (\Exception $e) {
            throw new CustomerSyncException(
                "FA error syncing customer from Square: " . $e->getMessage()
            );
        }
    }

    /**
     * Finds a Square customer by email address.
     *
     * @param string $email Email address to search for
     * @return Customer|null
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    public function findCustomerByEmail(string $email): ?Customer
    {
        if (empty($email)) {
            return null;
        }

        try {
            $api = $this->client->getCustomersApi();
            
            $request = new SearchCustomersRequest();
            $customerQuery = new CustomerQuery();
            $filter = new CustomerFilter();
            $emailFilter = new CustomerTextFilter();
            $emailFilter->setExact($email);
            $filter->setEmailAddress($emailFilter);
            $customerQuery->setFilter($filter);
            $request->setQuery($customerQuery);
            
            $result = $api->searchCustomers($request);
            
            if ($result->isSuccess()) {
                $customers = $result->getResult()->getCustomers();
                return !empty($customers) ? $customers[0] : null;
            }
        } catch (ApiException $e) {
            // Log error but don't throw for search failures
            if (function_exists('hook_invoke_all')) {
                $payload = [
                    'module' => 'ksf_FA_Square',
                    'level' => 'error',
                    'message' => "Error searching for customer by email {$email}: " . $e->getMessage(),
                ];
                hook_invoke_all('ksf_log', $payload);
            }
        }
        
        return null;
    }

    /**
     * Gets an FA debtor by debtor number.
     *
     * @param int $debtorNo FA debtor number
     * @return array|null Matched FA debtor
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    public function getCustomerByDebtorNo(int $debtorNo): ?array
    {
        return $this->debtorDao->getDebtor($debtorNo);
    }

    /**
     * Matches a Square customer to a FA debtor.
     *
     * @param string $email Email address
     * @param string $phone Phone number (optional)
     * @return array|null Matched FA debtor
     */
    public function matchCustomer(string $email, ?string $phone = null): ?array
    {
        // First try to match by email
        if (!empty($email)) {
            $debtor = $this->findDebtorByEmail($email);
            if ($debtor) {
                return $debtor;
            }
        }

        // Then try to match by phone
        if (!empty($phone)) {
            $debtor = $this->findDebtorByPhone($phone);
            if ($debtor) {
                return $debtor;
            }
        }

        // If no match found, return null
        return null;
    }

    /**
     * Gets all Square customers.
     *
     * @return array Array of Customer objects
     * @throws CustomerSyncException
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    public function getAllCustomers(): array
    {
        try {
            $api = $this->client->getCustomersApi();
            $result = $api->listCustomers();
            
            if ($result->isSuccess()) {
                return $result->getResult()->getCustomers() ?? [];
            }
            
            throw new CustomerSyncException("Failed to list customers from Square");
        } catch (ApiException $e) {
            throw new CustomerSyncException(
                "Square API error listing customers: " . $e->getMessage()
            );
        }
    }

    /**
     * Validates debtor data before sync.
     *
     * @param array $debtor Debtor data
     * @throws CustomerSyncException If validation fails
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function validateDebtorData(array $debtor): void
    {
        if (empty($debtor['name'] ?? '')) {
            throw new CustomerSyncException("Customer name is required");
        }

        if (empty($debtor['email'] ?? '') && empty($debtor['phone'] ?? '')) {
            throw new CustomerSyncException("Either email or phone is required for customer sync");
        }
    }

    /**
     * Validates Square customer data before sync.
     *
     * @param Customer $customer Square customer
     * @throws CustomerSyncException If validation fails
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function validateSquareCustomerData(Customer $customer): void
    {
        if (empty($customer->getGivenName())) {
            throw new CustomerSyncException("Customer given name is required");
        }
    }

    /**
     * Finds a Square customer by email.
     *
     * @param string $email Email to search for
     * @return Customer|null
     */
    private function findSquareCustomerByEmail(string $email): ?Customer
    {
        if (empty($email)) {
            return null;
        }
        return $this->findCustomerByEmail($email);
    }

    /**
     * Creates a new Square customer from FA debtor.
     *
     * @param array $debtor Debtor data
     * @return Customer Created customer
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function createSquareCustomer(array $debtor): Customer
    {
        $api = $this->client->getCustomersApi();
        
        $request = new CreateCustomerRequest();
        $request->setGivenName($this->extractName($debtor, 'given_name', $debtor['name']));
        $request->setFamilyName($this->extractName($debtor, 'family_name'));
        $request->setEmailAddress($debtor['email'] ?? '');
        $request->setPhoneNumber($debtor['phone'] ?? '');
        $request->setAddress($this->buildAddress($debtor));
        $request->setReferenceId('debtor_' . ($debtor['debtor_no'] ?? ''));
        $request->setNote('Synced from FrontAccounting');

        $result = $api->createCustomer($request);
        
        if (!$result->isSuccess()) {
            throw new CustomerSyncException(
                "Failed to create Square customer: " . $this->getApiErrorMessage($result->getErrors())
            );
        }

        $customer = $result->getResult()->getCustomer();
        
        // Store customer mapping in our database
        $this->squareCustomerDao->insertMapping([
            'fa_debtor_no' => $debtor['debtor_no'] ?? 0,
            'square_customer_id' => $customer->getId(),
            'sync_at' => date('Y-m-d H:i:s'),
        ]);

        return $customer;
    }

    /**
     * Updates an existing Square customer.
     *
     * @param Customer $existingCustomer Existing customer
     * @param array $debtor Debtor data
     * @return Customer Updated customer
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function updateSquareCustomer(Customer $existingCustomer, array $debtor): Customer
    {
        $api = $this->client->getCustomersApi();
        
        $request = new UpdateCustomerRequest();
        $request->setGivenName($this->extractName($debtor, 'given_name', $debtor['name']));
        $request->setFamilyName($this->extractName($debtor, 'family_name'));
        $request->setEmailAddress($debtor['email'] ?? '');
        $request->setPhoneNumber($debtor['phone'] ?? '');
        $request->setAddress($this->buildAddress($debtor));
        $request->setVersion($existingCustomer->getVersion());

        $result = $api->updateCustomer($existingCustomer->getId(), $request);
        
        if (!$result->isSuccess()) {
            throw new CustomerSyncException(
                "Failed to update Square customer: " . $this->getApiErrorMessage($result->getErrors())
            );
        }

        // Update our mapping
        $this->squareCustomerDao->updateMappingBySquareId($existingCustomer->getId(), [
            'fa_debtor_no' => $debtor['debtor_no'] ?? 0,
            'sync_at' => date('Y-m-d H:i:s'),
        ]);

        return $result->getResult()->getCustomer();
    }

    /**
     * Stages a Square customer for review instead of creating an FA debtor.
     *
     * Square must never write a debtor directly: staging + human review is the
     * contract (ksf_FA_ImportStagingProcessing owns the staging tables, and only ISU,
     * after review, may create the FA debtor/branch/contact). This method
     * therefore returns a *staging reference*, never a debtor record.
     *
     * The previous implementation built a debtor array locally, broadcast
     * 'stage_customer_data' to nobody, and returned that unsaved array as though
     * it were a created debtor -- so syncCustomerFromSquareToFA() reported
     * success for a debtor that did not exist.
     *
     * @param Customer $squareCustomer Square customer
     * @return array Staging reference: status, staging_id, source_customer_id
     * @throws CustomerSyncException If staging cannot be attempted
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function stageCustomerForReview(Customer $squareCustomer): array
    {
        $firstName = $squareCustomer->getGivenName() ?? '';
        $lastName = $squareCustomer->getFamilyName() ?? '';

        $dto = new \Ksfraser\StagingDto\StagingCustomer(
            'square_api',
            $squareCustomer->getId(),
            $squareCustomer->getEmailAddress() ?? '',
            $squareCustomer->getPhoneNumber() ?? '',
            $firstName,
            $lastName
        );

        return $this->stageCustomerDto($dto);
    }

    /**
     * Hands a StagingCustomer DTO to ISU and returns the staging reference.
     *
     * @param \Ksfraser\StagingDto\StagingCustomer $dto Customer DTO
     * @return array Staging reference
     * @throws CustomerSyncException If ISU is absent or rejects the payload
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function stageCustomerDto(\Ksfraser\StagingDto\StagingCustomer $dto): array
    {
        if (!function_exists('hook_invoke_first') && !function_exists('hook_invoke_all')) {
            throw new CustomerSyncException(
                'Import Staging unavailable: no hook dispatcher loaded, cannot stage customer'
            );
        }

        // Dispatched by CAPABILITY, not by module name. This previously called
        // hook_invoke('ksf_FA_ImportStagingProcessing', 'STAGE_ENTITY', ...),
        // hardcoding Square's choice of stager into Square -- a replacement
        // stager could not take over without Square being edited.
        //
        // hook_invoke_first is correct here, not hook_invoke_all: staging is a
        // request/response round trip (the stagingId comes back) with a single
        // owner, so a module that merely OBSERVES STAGE_ENTITY and returns null
        // must not intercept it.
        //
        // The responder requires a StagingEntity instance and replaces $data
        // wholesale with a response array (it cannot write offsets onto a DTO),
        // so re-check is_array() before reading offsets -- see AGENTS_ARCH.md
        // §11.2. That guard also covers a responder that declines and leaves the
        // DTO in place.
        $data = $dto;
        // hook_invoke_first only: a broadcast cannot serve a DTO capability,
        // because its return is the array_merge_recursive() of every provider's
        // reply rather than one response. Present in FA since 2.3.
        if (!function_exists('hook_invoke_first')) {
            throw new CustomerSyncException(
                'Import Staging unavailable: hook_invoke_first not loaded, cannot stage customer'
            );
        }

        $reply = hook_invoke_first('STAGE_ENTITY', $data);

        if (!is_array($data)) {
            throw new CustomerSyncException(
                'Import Staging did not return a response for STAGE_ENTITY'
            );
        }

        if (!empty($data['error'])) {
            throw new CustomerSyncException(
                'Import Staging rejected customer: ' . (string)$data['error']
            );
        }

        // hook_invoke_first returns the response itself; the hook_invoke_all
        // fallback merges it as the first element.
        $response = (is_array($reply) && isset($reply[0]) && is_array($reply[0])) ? $reply[0] : $data;
        $result = $response['result'] ?? [];

        return [
            'status' => 'staged',
            'staging_id' => isset($result['stagingId']) ? (int)$result['stagingId'] : 0,
            'source' => 'square_api',
            'source_customer_id' => $dto->getSourceId(),
            'email' => $dto->getEmail(),
            'fa_debtor_no' => null,
        ];
    }

    /**
     * Updates an existing FA debtor.
     *
     * Updating a debtor that already exists in FA is allowed: the
     * stage-and-review rule governs *creation*, not amendment of a record a
     * user already owns. The previous dead 'stage_customer_data' broadcast was
     * removed here because no module listens for it.
     *
     * @param array $existingDebtor Existing debtor
     * @param Customer $squareCustomer Square customer
     * @return array Updated debtor
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function updateDebtor(array $existingDebtor, Customer $squareCustomer): array
    {
        $updateData = [
            'name' => trim(($squareCustomer->getGivenName() ?? '') . ' ' . ($squareCustomer->getFamilyName() ?? '')),
            'email' => $squareCustomer->getEmailAddress() ?? '',
            'phone' => $squareCustomer->getPhoneNumber() ?? '',
        ];

        $this->debtorDao->updateDebtor($existingDebtor['debtor_no'], $updateData);

        // Update mapping
        $this->squareCustomerDao->updateMappingBySquareId($squareCustomer->getId(), [
            'sync_at' => date('Y-m-d H:i:s'),
        ]);

        return array_merge($existingDebtor, $updateData);
    }

    /**
     * Finds a FA debtor by email.
     *
     * @param string $email Email address
     * @return array|null
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function findDebtorByEmail(string $email): ?array
    {
        if (empty($email)) {
            return null;
        }

        // Use existing DAO to find debtor by email
        $result = $this->debtorDao->getByEmail($email);
        return $result !== false ? $result : null;
    }

    /**
     * Finds a FA debtor by phone.
     *
     * @param string $phone Phone number
     * @return array|null
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function findDebtorByPhone(string $phone): ?array
    {
        if (empty($phone)) {
            return null;
        }

        // Use existing DAO to find debtor by phone
        $result = $this->debtorDao->getByPhone($phone);
        return $result !== false ? $result : null;
    }

    /**
     * Extracts name parts from debtor data.
     *
     * @param array $debtor Debtor data
     * @param string $part Name part to extract (given_name, family_name)
     * @param string $default Default value
     * @return string
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function extractName(array $debtor, string $part, string $default = ''): string
    {
        // Check for mapped fields first
        foreach ($this->nameFieldMapping as $field => $mappedPart) {
            if ($mappedPart === $part && isset($debtor[$field])) {
                return $debtor[$field];
            }
        }

        // For given_name, use full name if not specified
        if ($part === 'given_name' && empty($debtor[$part])) {
            return $default;
        }

        return $debtor[$part] ?? $default;
    }

    /**
     * Builds Square address from debtor data.
     *
     * @param array $debtor Debtor data
     * @return Address|null
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function buildAddress(array $debtor): ?Address
    {
        $address = new Address();
        $hasData = false;
        
        if (!empty($debtor['address1'])) {
            $address->setAddressLine1($debtor['address1']);
            $hasData = true;
        }
        
        if (!empty($debtor['address2'])) {
            $address->setAddressLine2($debtor['address2']);
            $hasData = true;
        }
        
        if (!empty($debtor['city'])) {
            $address->setLocality($debtor['city']);
            $hasData = true;
        }
        
        if (!empty($debtor['state'])) {
            $address->setAdministrativeDistrictLevel1($debtor['state']);
            $hasData = true;
        }
        
        if (!empty($debtor['zip'])) {
            $address->setPostalCode($debtor['zip']);
            $hasData = true;
        }
        
        if (!empty($debtor['country'])) {
            $address->setCountry($debtor['country']);
            $hasData = true;
        }

        return $hasData ? $address : null;
    }

    /**
     * Extracts error message from API response.
     *
     * @param array $errors API errors
     * @return string Error message
     */
    /**
     * @BABOK Related: NFR-ISU-007
     */
    private function getApiErrorMessage(array $errors): string
    {
        $messages = array_map(function ($error) {
            return $error->getDetail() ?? $error->getCode() ?? 'Unknown error';
        }, $errors);
        
        return implode('; ', $messages);
    }

/**
       * Bulk refresh: stage every Square customer for ISU review.
       *
       * Square must NEVER create FA customers directly -- only ISU, after human
       * review, may create the debtor/branch/contact. This method therefore hands
       * every Square customer to ISU's STAGE_ENTITY responder (via the same
       * stageCustomerForReview() path used by incremental sync) and reports the
       * per-customer staging outcome. It previously called CRM's CREATE_CUSTOMER
       * responder, which is forbidden: FAR creation is exclusively ISU's job.
       *
       * @return array Per-customer outcome: status staged|failed
       */
    /**
     * @BABOK Related: NFR-ISU-007
     */
      public function refreshAllCustomers(): array
      {
          $allCustomers = $this->getAllCustomers();
          $results = [];
  
          foreach ($allCustomers as $customer) {
              try {
                  $reference = $this->stageCustomerForReview($customer);
  
                  $results[] = [
                      'customer_id' => $customer->getId(),
                      'status' => $reference['status'],
                      'staging_id' => $reference['staging_id'],
                      'source' => $reference['source'],
                      'source_customer_id' => $reference['source_customer_id'],
                      'email' => $reference['email'],
                      'fa_debtor_no' => null,
                  ];
              } catch (\Exception $e) {
                  $results[] = [
                      'customer_id' => $customer->getId(),
                      'status' => 'failed',
                      'error' => $e->getMessage(),
                  ];
              }
          }
  
          return $results;
      }
}