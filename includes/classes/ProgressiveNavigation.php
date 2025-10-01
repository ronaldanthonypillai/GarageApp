<?php
/**
 * Progressive Navigation Class
 * Handles the workflow navigation between Customer → Vehicle → Work Order → Schedule
 */
class ProgressiveNavigation {
    private $conn;

    public function __construct($conn) {
        $this->conn = $conn;
    }
    
    /**
     * Get the next step in the workflow based on current step
     */
    public function getNextStep($currentStep, $resourceId = null) {
        $workflow = [
            'customer' => [
                'next' => 'vehicle',
                'nextUrl' => 'vehicle_add.php',
                'nextTitle' => 'Add Vehicle',
                'nextDescription' => 'Add a vehicle for this customer'
            ],
            'vehicle' => [
                'next' => 'work_order',
                'nextUrl' => 'work_order_add.php',
                'nextTitle' => 'Create Work Order',
                'nextDescription' => 'Create a work order for this vehicle'
            ],
            'work_order' => [
                'next' => 'schedule',
                'nextUrl' => 'schedule.php',
                'nextTitle' => 'Schedule Work',
                'nextDescription' => 'Assign mechanic and schedule the work'
            ],
            'schedule' => [
                'next' => 'complete',
                'nextUrl' => 'workflow_dashboard.php',
                'nextTitle' => 'Workflow Complete',
                'nextDescription' => 'All steps completed successfully'
            ]
        ];
        
        return $workflow[$currentStep] ?? null;
    }
    
    /**
     * Get the previous step in the workflow
     */
    public function getPreviousStep($currentStep) {
        $workflow = [
            'vehicle' => [
                'prev' => 'customer',
                'prevUrl' => 'customers.php',
                'prevTitle' => 'View Customers'
            ],
            'work_order' => [
                'prev' => 'vehicle',
                'prevUrl' => 'vehicles.php',
                'prevTitle' => 'View Vehicles'
            ],
            'schedule' => [
                'prev' => 'work_order',
                'prevUrl' => 'work_orders.php',
                'prevTitle' => 'View Work Orders'
            ]
        ];
        
        return $workflow[$currentStep] ?? null;
    }
    
    /**
     * Generate SweetAlert configuration for success with next step
     */
    public function getSuccessAlert($currentStep, $resourceId = null, $resourceName = null) {
        $nextStep = $this->getNextStep($currentStep, $resourceId);
        $prevStep = $this->getPreviousStep($currentStep);
        
        if (!$nextStep) {
            // Final step - show completion message
            return [
                'icon' => 'success',
                'title' => 'Success!',
                'text' => $resourceName ? "{$resourceName} has been added successfully." : 'Operation completed successfully.',
                'showConfirmButton' => true,
                'confirmButtonText' => 'View Dashboard',
                'confirmButtonColor' => '#6f42c1',
                'showCancelButton' => false
            ];
        }
        
        // Show next step option
        return [
            'icon' => 'success',
            'title' => 'Success!',
            'text' => $resourceName ? "{$resourceName} has been added successfully." : 'Operation completed successfully.',
            'showConfirmButton' => true,
            'confirmButtonText' => "Next: {$nextStep['nextTitle']}",
            'confirmButtonColor' => '#6f42c1',
            'showCancelButton' => true,
            'cancelButtonText' => $prevStep ? $prevStep['prevTitle'] : 'View All',
            'cancelButtonColor' => '#6c757d'
        ];
    }
    
    /**
     * Get JavaScript for handling the alert actions
     */
    public function getAlertJavaScript($currentStep, $resourceId = null) {
        $nextStep = $this->getNextStep($currentStep, $resourceId);
        $prevStep = $this->getPreviousStep($currentStep);
        
        if (!$nextStep) {
            return "
                .then((result) => {
                    if (result.isConfirmed) {
                        window.location.href = 'workflow_dashboard.php';
                    }
                });
            ";
        }
        
        $nextUrl = $nextStep['nextUrl'];
        $prevUrl = $prevStep ? $prevStep['prevUrl'] : 'customers.php';
        
        // Add parameters to next URL if needed
        if ($resourceId && $currentStep === 'customer') {
            $nextUrl .= "?customer_id={$resourceId}";
        } elseif ($resourceId && $currentStep === 'vehicle') {
            $nextUrl .= "?vehicle_id={$resourceId}";
        } elseif ($resourceId && $currentStep === 'work_order') {
            $nextUrl .= "?work_order_id={$resourceId}";
        }
        
        return "
            .then((result) => {
                if (result.isConfirmed) {
                    window.location.href = '{$nextUrl}';
                } else if (result.isDismissed) {
                    window.location.href = '{$prevUrl}';
                }
            });
        ";
    }
}
?>
