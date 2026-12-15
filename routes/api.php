<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AnalyticsController;
use App\Http\Controllers\Api\ApsMesController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EvaluationController;
use App\Http\Controllers\Api\FinanceController;
use App\Http\Controllers\Api\HrController;
use App\Http\Controllers\Api\IntakeController;
use App\Http\Controllers\Api\InternalController;
use App\Http\Controllers\Api\MrpController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\OrderFlowController;
use App\Http\Controllers\Api\PdmController;
use App\Http\Controllers\Api\PlanningController;
use App\Http\Controllers\Api\PricingController;
use App\Http\Controllers\Api\QualityController;
use App\Http\Controllers\Api\QuarterController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ResourceController;
use App\Http\Controllers\Api\WarehouseController;
use App\Http\Controllers\Api\WarrantyController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login'])->middleware('throttle:10,1');

Route::middleware('api.token')->group(function () {
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/logout', [AuthController::class, 'logout']);

    Route::get('/dashboard', [DashboardController::class, 'index']);
    Route::get('/reports', [ReportController::class, 'index']);
    Route::get('/reports/filters', [ReportController::class, 'filters']);
    Route::get('/reports/{report}', [ReportController::class, 'show']);

    /*
    | Module 1 · Hồ sơ kỹ thuật (PDM)
    */
    Route::prefix('pdm')->group(function () {
        Route::get('/stats', [PdmController::class, 'stats']);
        Route::get('/versions', [PdmController::class, 'versions']);
        Route::post('/versions', [PdmController::class, 'store']);
        Route::get('/versions/{id}', [PdmController::class, 'show'])->whereNumber('id');
        Route::put('/versions/{id}', [PdmController::class, 'update'])->whereNumber('id');
        Route::post('/versions/{id}/clone', [PdmController::class, 'clone'])->whereNumber('id');
        Route::post('/versions/{id}/submit', [PdmController::class, 'submit'])->whereNumber('id');
        Route::post('/versions/{id}/approve', [PdmController::class, 'approve'])->whereNumber('id');
        Route::post('/versions/{id}/reject', [PdmController::class, 'reject'])->whereNumber('id');
        Route::get('/versions/{id}/compare/{other}', [PdmController::class, 'compare'])->whereNumber('id')->whereNumber('other');
    });

    /*
    | Module 2 · Điều hành kho theo lô
    */
    Route::prefix('kho')->group(function () {
        Route::get('/summary', [WarehouseController::class, 'summary']);
        Route::get('/lots', [WarehouseController::class, 'lots']);
        Route::get('/holds', [WarehouseController::class, 'holds']);
        Route::get('/transactions', [WarehouseController::class, 'transactions']);
        Route::get('/lookups', [WarehouseController::class, 'lookups']);
        Route::post('/receive', [WarehouseController::class, 'receive']);
        Route::post('/issue', [WarehouseController::class, 'issue']);
        Route::post('/return', [WarehouseController::class, 'returnStock']);
        Route::post('/adjust', [WarehouseController::class, 'adjust']);
        Route::post('/hold', [WarehouseController::class, 'hold']);
        Route::post('/holds/{id}/release', [WarehouseController::class, 'release'])->whereNumber('id');
        Route::get('/stocktakes', [WarehouseController::class, 'stocktakes']);
        Route::get('/stocktakes/{id}', [WarehouseController::class, 'stocktake'])->whereNumber('id');
        Route::post('/stocktakes', [WarehouseController::class, 'createStocktake']);
        Route::post('/stocktakes/{id}/post', [WarehouseController::class, 'postStocktake'])->whereNumber('id');
    });

    /*
    | Module 3 · MRP & mua hàng
    */
    Route::prefix('mrp')->group(function () {
        Route::get('/runs', [MrpController::class, 'runs']);
        Route::post('/run', [MrpController::class, 'run']);
        Route::get('/runs/{id}', [MrpController::class, 'show'])->whereNumber('id');
        Route::get('/versions', [MrpController::class, 'versions']);
        Route::get('/requests', [MrpController::class, 'requests']);
        Route::get('/requests/{id}', [MrpController::class, 'requestDetail'])->whereNumber('id');
        Route::post('/requests', [MrpController::class, 'createRequest']);
        Route::post('/requests/{id}/approve', [MrpController::class, 'approveRequest'])->whereNumber('id');
        Route::post('/requests/{id}/reject', [MrpController::class, 'rejectRequest'])->whereNumber('id');
        Route::post('/requests/{id}/orders', [MrpController::class, 'createOrders'])->whereNumber('id');
        Route::get('/orders', [MrpController::class, 'orders']);
        Route::get('/orders/{id}', [MrpController::class, 'orderDetail'])->whereNumber('id');
        Route::post('/orders/{id}/approve', [MrpController::class, 'approveOrder'])->whereNumber('id');
        Route::post('/orders/lines/{lineId}/receive', [MrpController::class, 'receiveOrderLine'])->whereNumber('lineId');
    });

    /*
    | Module 4 · Lịch xưởng & công suất
    */
    Route::prefix('ke-hoach')->group(function () {
        Route::get('/stats', [PlanningController::class, 'stats']);
        Route::get('/board', [PlanningController::class, 'board']);
        Route::get('/schedule', [PlanningController::class, 'schedule']);
        Route::post('/schedule', [PlanningController::class, 'storeSchedule']);
        Route::put('/schedule/{id}', [PlanningController::class, 'updateSchedule'])->whereNumber('id');
        Route::delete('/schedule/{id}', [PlanningController::class, 'deleteSchedule'])->whereNumber('id');
        Route::post('/capacity/bulk', [PlanningController::class, 'bulkCapacity']);
        Route::get('/worklogs', [PlanningController::class, 'worklogs']);
        Route::post('/worklogs', [PlanningController::class, 'storeWorklog']);
        Route::put('/worklogs/{id}', [PlanningController::class, 'updateWorklog'])->whereNumber('id');
        Route::delete('/worklogs/{id}', [PlanningController::class, 'deleteWorklog'])->whereNumber('id');
        Route::get('/lookups', [PlanningController::class, 'lookups']);
        Route::post('/lenh/{id}/plan', [PlanningController::class, 'planLenh'])->whereNumber('id');
    });

    /*
    | Module 5 · Nhân sự & chấm công
    */
    Route::prefix('nhan-su')->group(function () {
        Route::get('/stats', [HrController::class, 'stats']);
        Route::get('/employees', [HrController::class, 'employees']);
        Route::get('/employees/{id}', [HrController::class, 'employeeDetail'])->whereNumber('id');
        Route::get('/attendance', [HrController::class, 'attendanceMonth']);
        Route::get('/attendance/day', [HrController::class, 'attendanceDay']);
        Route::post('/attendance', [HrController::class, 'saveAttendance']);
        Route::post('/attendance/generate', [HrController::class, 'generateAttendance']);
        Route::get('/payroll', [HrController::class, 'payroll']);
    });

    /*
    | Module 6 · Đơn hàng & lệnh sản xuất
    */
    Route::prefix('don-hang')->group(function () {
        Route::get('/stats', [OrderController::class, 'stats']);
        Route::get('/lookups', [OrderController::class, 'lookups']);
        Route::get('/requests', [OrderController::class, 'requests']);
        Route::get('/requests/{id}', [OrderController::class, 'requestDetail'])->whereNumber('id');
        Route::post('/requests/{id}/confirm', [OrderController::class, 'confirmRequest'])->whereNumber('id');
        Route::post('/requests/{id}/convert', [OrderController::class, 'convertRequest'])->whereNumber('id');
        Route::get('/orders', [OrderController::class, 'orders']);
        Route::get('/orders/{id}', [OrderController::class, 'orderDetail'])->whereNumber('id');
        Route::post('/orders/{id}/status', [OrderController::class, 'setOrderStatus'])->whereNumber('id');
        Route::post('/orders/{id}/convert', [OrderController::class, 'convertOrder'])->whereNumber('id');
        Route::get('/work-orders', [OrderController::class, 'workOrders']);
        Route::get('/work-orders/{id}', [OrderController::class, 'workOrderDetail'])->whereNumber('id');
        Route::post('/work-orders/{id}/requirements', [OrderController::class, 'generateRequirements'])->whereNumber('id');
        Route::post('/work-orders/{id}/status', [OrderController::class, 'setWorkStatus'])->whereNumber('id');
        Route::post('/allocations/update', [OrderController::class, 'updateAllocation']);
        Route::post('/prices', [OrderController::class, 'proposePrice']);
        Route::post('/prices/{id}/approve', [OrderController::class, 'approvePrice'])->whereNumber('id');

        /*
        | Quy trình quản trị đơn hàng 9 bước — TO-BE V3.3
        */
        Route::prefix('quy-trinh')->group(function () {
            Route::get('/', [OrderFlowController::class, 'index']);
            Route::get('/lookups', [OrderFlowController::class, 'lookups']);
            Route::get('/kpi', [OrderFlowController::class, 'kpi']);
            Route::get('/{id}', [OrderFlowController::class, 'show'])->whereNumber('id');
            Route::post('/{id}/muc-do-phuc-tap', [OrderFlowController::class, 'setComplexity'])->whereNumber('id');
            Route::post('/{id}/giai-doan', [OrderFlowController::class, 'setStage'])->whereNumber('id');
            Route::post('/{id}/cong', [OrderFlowController::class, 'setGate'])->whereNumber('id');
            Route::post('/{id}/dong/{lineId}/cung-ung', [OrderFlowController::class, 'supplyDecision'])->whereNumber('id')->whereNumber('lineId');
            Route::post('/{id}/dong/{lineId}/giu-hang', [OrderFlowController::class, 'reserve'])->whereNumber('id')->whereNumber('lineId');
            Route::post('/giu-hang/{holdId}/nha', [OrderFlowController::class, 'releaseHold'])->whereNumber('holdId');
            Route::post('/{id}/ban-giao', [OrderFlowController::class, 'createHandover'])->whereNumber('id');
            Route::post('/ban-giao/{handoverId}/phan-hoi', [OrderFlowController::class, 'respondHandover'])->whereNumber('handoverId');
            Route::post('/{id}/thanh-toan', [OrderFlowController::class, 'recordPayment'])->whereNumber('id');
            Route::post('/thanh-toan/{paymentId}/xac-nhan', [OrderFlowController::class, 'confirmPayment'])->whereNumber('paymentId');
            Route::post('/{id}/giao-hang', [OrderFlowController::class, 'recordDelivery'])->whereNumber('id');
            Route::post('/giao-hang/{deliveryId}/nghiem-thu', [OrderFlowController::class, 'recordAcceptance'])->whereNumber('deliveryId');
            Route::post('/{id}/sau-ban', [OrderFlowController::class, 'afterSales'])->whereNumber('id');
        });
    });

    /*
    | Module 7 · Chất lượng & nghiệm thu
    */
    Route::prefix('chat-luong')->group(function () {
        Route::get('/stats', [QualityController::class, 'stats']);
        Route::get('/lookups', [QualityController::class, 'lookups']);
        Route::get('/inspections', [QualityController::class, 'inspections']);
        Route::get('/inspections/{id}', [QualityController::class, 'inspectionDetail'])->whereNumber('id');
        Route::post('/inspections', [QualityController::class, 'storeInspection']);
        Route::put('/inspections/{id}', [QualityController::class, 'updateInspection'])->whereNumber('id');
        Route::post('/inspections/{id}/defects', [QualityController::class, 'addDefect'])->whereNumber('id');
        Route::delete('/defects/{id}', [QualityController::class, 'deleteDefect'])->whereNumber('id');
        Route::get('/deliveries', [QualityController::class, 'deliveries']);
        Route::get('/deliveries/{id}', [QualityController::class, 'deliveryDetail'])->whereNumber('id');
        Route::post('/deliveries', [QualityController::class, 'storeDelivery']);
        Route::post('/deliveries/{id}/accept', [QualityController::class, 'acceptDelivery'])->whereNumber('id');
        Route::get('/incidents', [QualityController::class, 'incidents']);
        Route::get('/incidents/{id}', [QualityController::class, 'incidentDetail'])->whereNumber('id');
        Route::post('/incidents', [QualityController::class, 'storeIncident']);
        Route::put('/incidents/{id}', [QualityController::class, 'updateIncident'])->whereNumber('id');
        Route::post('/incidents/{id}/responsibilities', [QualityController::class, 'addResponsibility'])->whereNumber('id');
        Route::delete('/responsibilities/{id}', [QualityController::class, 'deleteResponsibility'])->whereNumber('id');
        Route::post('/incidents/{id}/close', [QualityController::class, 'closeIncident'])->whereNumber('id');
    });

    /*
    | Module 8 · Tài chính & chi phí
    */
    Route::prefix('tai-chinh')->group(function () {
        Route::get('/stats', [FinanceController::class, 'stats']);
        Route::get('/lookups', [FinanceController::class, 'lookups']);
        Route::get('/costs', [FinanceController::class, 'costs']);
        Route::get('/costs/{id}', [FinanceController::class, 'costDetail'])->whereNumber('id');
        Route::post('/costs', [FinanceController::class, 'storeCost']);
        Route::put('/costs/{id}', [FinanceController::class, 'updateCost'])->whereNumber('id');
        Route::delete('/costs/{id}', [FinanceController::class, 'deleteCost'])->whereNumber('id');
        Route::post('/costs/{id}/submit', [FinanceController::class, 'submitCost'])->whereNumber('id');
        Route::post('/costs/{id}/approve', [FinanceController::class, 'approveCost'])->whereNumber('id');
        Route::post('/costs/{id}/reject', [FinanceController::class, 'rejectCost'])->whereNumber('id');
        Route::post('/costs/{id}/allocations', [FinanceController::class, 'allocateCost'])->whereNumber('id');
        Route::get('/periods', [FinanceController::class, 'periods']);
        Route::post('/periods/{id}/close', [FinanceController::class, 'closePeriod'])->whereNumber('id');
        Route::post('/periods/{id}/reopen', [FinanceController::class, 'reopenPeriod'])->whereNumber('id');
        Route::get('/kpi', [FinanceController::class, 'kpi']);
    });

    /*
    | Module 9 · Quản trị hệ thống
    */
    Route::prefix('quan-tri')->group(function () {
        Route::get('/stats', [AdminController::class, 'stats']);
        Route::get('/accounts', [AdminController::class, 'accounts']);
        Route::get('/accounts/{id}', [AdminController::class, 'accountDetail'])->whereNumber('id');
        Route::post('/accounts', [AdminController::class, 'storeAccount']);
        Route::put('/accounts/{id}', [AdminController::class, 'updateAccount'])->whereNumber('id');
        Route::delete('/accounts/{id}', [AdminController::class, 'deleteAccount'])->whereNumber('id');
        Route::post('/accounts/{id}/reset-password', [AdminController::class, 'resetPassword'])->whereNumber('id');
        Route::post('/accounts/{id}/toggle', [AdminController::class, 'toggleAccount'])->whereNumber('id');
        Route::post('/accounts/{id}/roles', [AdminController::class, 'assignRole'])->whereNumber('id');
        Route::delete('/assignments/{id}', [AdminController::class, 'removeRole'])->whereNumber('id');
        Route::post('/accounts/{id}/tokens/revoke', [AdminController::class, 'revokeUserTokens'])->whereNumber('id');
        Route::get('/roles', [AdminController::class, 'roles']);
        Route::get('/roles/{id}', [AdminController::class, 'roleDetail'])->whereNumber('id');
        Route::post('/roles', [AdminController::class, 'storeRole']);
        Route::put('/roles/{id}', [AdminController::class, 'updateRole'])->whereNumber('id');
        Route::delete('/roles/{id}', [AdminController::class, 'deleteRole'])->whereNumber('id');
        Route::post('/roles/{id}/permissions', [AdminController::class, 'syncPermissions'])->whereNumber('id');
        Route::get('/permissions', [AdminController::class, 'permissions']);
        Route::post('/permissions', [AdminController::class, 'storePermission']);
        Route::put('/permissions/{id}', [AdminController::class, 'updatePermission'])->whereNumber('id');
        Route::delete('/permissions/{id}', [AdminController::class, 'deletePermission'])->whereNumber('id');
        Route::get('/tokens', [AdminController::class, 'tokens']);
        Route::post('/tokens', [AdminController::class, 'issueToken']);
        Route::post('/tokens/{id}/revoke', [AdminController::class, 'revokeToken'])->whereNumber('id');
        Route::get('/logs', [AdminController::class, 'logs']);
        Route::get('/logs/filters', [AdminController::class, 'logFilters']);
        Route::get('/configs', [AdminController::class, 'configs']);
        Route::post('/configs', [AdminController::class, 'storeConfig']);
        Route::put('/configs/{id}', [AdminController::class, 'updateConfig'])->whereNumber('id');
        Route::delete('/configs/{id}', [AdminController::class, 'deleteConfig'])->whereNumber('id');
    });

    /*
    | Module 10 — Định giá & báo giá nội bộ
    */
    Route::prefix('dinh-gia')->group(function () {
        Route::get('/stats', [PricingController::class, 'stats']);
        Route::get('/lookups', [PricingController::class, 'lookups']);
        Route::get('/quotes', [PricingController::class, 'quotes']);
        Route::get('/quotes/{id}', [PricingController::class, 'quoteDetail'])->whereNumber('id');
        Route::post('/quotes', [PricingController::class, 'storeQuote']);
        Route::put('/quotes/{id}', [PricingController::class, 'updateQuote'])->whereNumber('id');
        Route::delete('/quotes/{id}', [PricingController::class, 'deleteQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/lines', [PricingController::class, 'addLine'])->whereNumber('id');
        Route::delete('/lines/{id}', [PricingController::class, 'deleteLine'])->whereNumber('id');
        Route::post('/quotes/{id}/calculate', [PricingController::class, 'calculate'])->whereNumber('id');
        Route::post('/quotes/{id}/offers', [PricingController::class, 'addOffer'])->whereNumber('id');
        Route::post('/quotes/{id}/agree', [PricingController::class, 'agree'])->whereNumber('id');
        Route::post('/quotes/{id}/submit', [PricingController::class, 'submit'])->whereNumber('id');
        Route::post('/quotes/{id}/approve', [PricingController::class, 'approve'])->whereNumber('id');
        Route::post('/quotes/{id}/return', [PricingController::class, 'returnQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/reject', [PricingController::class, 'reject'])->whereNumber('id');
        Route::post('/quotes/{id}/revise', [PricingController::class, 'revise'])->whereNumber('id');
    });

    /*
    | Module 11 — Bảo hành, làm lại & phục chế
    */
    Route::prefix('bao-hanh')->group(function () {
        Route::get('/stats', [WarrantyController::class, 'stats']);
        Route::get('/lookups', [WarrantyController::class, 'lookups']);
        Route::get('/cases', [WarrantyController::class, 'cases']);
        Route::get('/reworks', [WarrantyController::class, 'reworks']);
        Route::get('/cases/{id}', [WarrantyController::class, 'caseDetail'])->whereNumber('id');
        Route::post('/cases', [WarrantyController::class, 'storeCase']);
        Route::put('/cases/{id}', [WarrantyController::class, 'updateCase'])->whereNumber('id');
        Route::post('/cases/{id}/causes', [WarrantyController::class, 'addCause'])->whereNumber('id');
        Route::delete('/causes/{id}', [WarrantyController::class, 'deleteCause'])->whereNumber('id');
        Route::post('/cases/{id}/allocations', [WarrantyController::class, 'addAllocation'])->whereNumber('id');
        Route::delete('/allocations/{id}', [WarrantyController::class, 'deleteAllocation'])->whereNumber('id');
        Route::post('/cases/{id}/submit', [WarrantyController::class, 'submit'])->whereNumber('id');
        Route::post('/cases/{id}/approve', [WarrantyController::class, 'approve'])->whereNumber('id');
        Route::post('/cases/{id}/return', [WarrantyController::class, 'returnCase'])->whereNumber('id');
        Route::post('/cases/{id}/reject', [WarrantyController::class, 'reject'])->whereNumber('id');
        Route::post('/cases/{id}/reworks', [WarrantyController::class, 'addRework'])->whereNumber('id');
        Route::put('/reworks/{id}', [WarrantyController::class, 'updateRework'])->whereNumber('id');
        Route::post('/cases/{id}/finish', [WarrantyController::class, 'finish'])->whereNumber('id');
        Route::post('/cases/{id}/close', [WarrantyController::class, 'close'])->whereNumber('id');
    });

    /*
    | Module 12 · Đánh giá hiệu quả & KPI (Nhóm 18)
    */
    Route::prefix('danh-gia')->group(function () {
        Route::get('/stats', [EvaluationController::class, 'stats']);
        Route::get('/lookups', [EvaluationController::class, 'lookups']);
        Route::get('/definitions', [EvaluationController::class, 'definitions']);
        Route::get('/definitions/{id}', [EvaluationController::class, 'definitionDetail'])->whereNumber('id');
        Route::post('/definitions', [EvaluationController::class, 'storeDefinition']);
        Route::put('/definitions/{id}', [EvaluationController::class, 'updateDefinition'])->whereNumber('id');
        Route::delete('/definitions/{id}', [EvaluationController::class, 'deleteDefinition'])->whereNumber('id');
        Route::get('/snapshots', [EvaluationController::class, 'snapshots']);
        Route::post('/snapshots/compute', [EvaluationController::class, 'compute']);
        Route::get('/snapshots/{id}', [EvaluationController::class, 'snapshotDetail'])->whereNumber('id');
        Route::post('/snapshots/{id}/lock', [EvaluationController::class, 'lock'])->whereNumber('id');
        Route::post('/snapshots/{id}/unlock', [EvaluationController::class, 'unlock'])->whereNumber('id');
        Route::get('/improvements', [EvaluationController::class, 'improvements']);
        Route::post('/improvements', [EvaluationController::class, 'storeImprovement']);
        Route::put('/improvements/{id}', [EvaluationController::class, 'updateImprovement'])->whereNumber('id');
        Route::delete('/improvements/{id}', [EvaluationController::class, 'deleteImprovement'])->whereNumber('id');
        Route::get('/notes', [EvaluationController::class, 'notes']);
        Route::post('/notes', [EvaluationController::class, 'storeNote']);
        Route::delete('/notes/{id}', [EvaluationController::class, 'deleteNote'])->whereNumber('id');
        Route::get('/analysis', [EvaluationController::class, 'analysis']);
    });

    /*
    | Module 13 · Báo cáo & hỗ trợ quyết định (Nhóm 19)
    */
    Route::prefix('phan-tich')->group(function () {
        Route::get('/stats', [AnalyticsController::class, 'stats']);
        Route::get('/lookups', [AnalyticsController::class, 'lookups']);
        Route::get('/templates', [AnalyticsController::class, 'templates']);
        Route::post('/templates', [AnalyticsController::class, 'storeTemplate']);
        Route::put('/templates/{id}', [AnalyticsController::class, 'updateTemplate'])->whereNumber('id');
        Route::delete('/templates/{id}', [AnalyticsController::class, 'deleteTemplate'])->whereNumber('id');
        Route::get('/widgets', [AnalyticsController::class, 'widgets']);
        Route::post('/widgets', [AnalyticsController::class, 'storeWidget']);
        Route::put('/widgets/{id}', [AnalyticsController::class, 'updateWidget'])->whereNumber('id');
        Route::delete('/widgets/{id}', [AnalyticsController::class, 'deleteWidget'])->whereNumber('id');
        Route::get('/dashboard', [AnalyticsController::class, 'dashboard']);
        Route::post('/dashboard/config', [AnalyticsController::class, 'saveConfig']);
        Route::get('/alerts', [AnalyticsController::class, 'alerts']);
        Route::post('/alerts/compute', [AnalyticsController::class, 'computeAlerts']);
        Route::post('/alerts/{id}/ack', [AnalyticsController::class, 'ackAlert'])->whereNumber('id');
        Route::post('/alerts/{id}/resolve', [AnalyticsController::class, 'resolveAlert'])->whereNumber('id');
        Route::post('/alerts/{id}/dismiss', [AnalyticsController::class, 'dismissAlert'])->whereNumber('id');
        Route::get('/drilldown/{id}', [AnalyticsController::class, 'drilldown'])->whereNumber('id');
        Route::get('/export/{id}', [AnalyticsController::class, 'export'])->whereNumber('id');
        Route::get('/forecast', [AnalyticsController::class, 'forecast']);
    });

    /*
    | Module 14 — Mô hình kinh doanh nội bộ & cơ cấu chi phí (Nhóm 02 + 03)
    */
    Route::prefix('noi-bo')->group(function () {
        Route::get('/stats', [InternalController::class, 'stats']);
        Route::get('/lookups', [InternalController::class, 'lookups']);
        Route::get('/analysis', [InternalController::class, 'analysis']);
        Route::get('/quotes', [InternalController::class, 'quotes']);
        Route::get('/quotes/{id}', [InternalController::class, 'quoteDetail'])->whereNumber('id');
        Route::post('/quotes', [InternalController::class, 'storeQuote']);
        Route::put('/quotes/{id}', [InternalController::class, 'updateQuote'])->whereNumber('id');
        Route::delete('/quotes/{id}', [InternalController::class, 'deleteQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/submit', [InternalController::class, 'submitQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/approve', [InternalController::class, 'approveQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/return', [InternalController::class, 'returnQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/reject', [InternalController::class, 'rejectQuote'])->whereNumber('id');
        Route::post('/quotes/{id}/revise', [InternalController::class, 'reviseQuote'])->whereNumber('id');
        Route::get('/acceptances', [InternalController::class, 'acceptances']);
        Route::post('/acceptances', [InternalController::class, 'storeAcceptance']);
        Route::delete('/acceptances/{id}', [InternalController::class, 'deleteAcceptance'])->whereNumber('id');
        Route::get('/costs', [InternalController::class, 'costs']);
        Route::post('/costs', [InternalController::class, 'storeCost']);
        Route::put('/costs/{id}', [InternalController::class, 'updateCost'])->whereNumber('id');
        Route::post('/costs/{id}/approve', [InternalController::class, 'approveCost'])->whereNumber('id');
        Route::post('/costs/{id}/reject', [InternalController::class, 'rejectCost'])->whereNumber('id');
        Route::delete('/costs/{id}', [InternalController::class, 'deleteCost'])->whereNumber('id');
        Route::get('/references', [InternalController::class, 'references']);
        Route::post('/references', [InternalController::class, 'storeReference']);
        Route::put('/references/{id}', [InternalController::class, 'updateReference'])->whereNumber('id');
        Route::delete('/references/{id}', [InternalController::class, 'deleteReference'])->whereNumber('id');
        Route::get('/categories', [InternalController::class, 'categories']);
        Route::post('/categories', [InternalController::class, 'storeCategory']);
        Route::put('/categories/{id}', [InternalController::class, 'updateCategory'])->whereNumber('id');
        Route::delete('/categories/{id}', [InternalController::class, 'deleteCategory'])->whereNumber('id');
        Route::get('/estimates', [InternalController::class, 'estimates']);
        Route::post('/estimates', [InternalController::class, 'storeEstimate']);
        Route::put('/estimates/{id}', [InternalController::class, 'updateEstimate'])->whereNumber('id');
        Route::delete('/estimates/{id}', [InternalController::class, 'deleteEstimate'])->whereNumber('id');
        Route::get('/policies', [InternalController::class, 'policies']);
        Route::post('/policies', [InternalController::class, 'storePolicy']);
        Route::put('/policies/{id}', [InternalController::class, 'updatePolicy'])->whereNumber('id');
        Route::delete('/policies/{id}', [InternalController::class, 'deletePolicy'])->whereNumber('id');
        Route::get('/scenarios', [InternalController::class, 'scenarios']);
        Route::post('/scenarios', [InternalController::class, 'computeScenario']);
        Route::delete('/scenarios/{id}', [InternalController::class, 'deleteScenario'])->whereNumber('id');
    });

    /*
    | Module 15 — Bù trừ lợi nhuận theo quý (Nhóm 04)
    */
    Route::prefix('quy')->group(function () {
        Route::get('/stats', [QuarterController::class, 'stats']);
        Route::get('/lookups', [QuarterController::class, 'lookups']);
        Route::get('/periods', [QuarterController::class, 'periods']);
        Route::post('/periods', [QuarterController::class, 'storePeriod']);
        Route::put('/periods/{id}', [QuarterController::class, 'updatePeriod'])->whereNumber('id');
        Route::post('/periods/{id}/close', [QuarterController::class, 'closePeriod'])->whereNumber('id');
        Route::post('/periods/{id}/reopen', [QuarterController::class, 'reopenPeriod'])->whereNumber('id');
        Route::get('/results', [QuarterController::class, 'results']);
        Route::post('/results', [QuarterController::class, 'storeResult']);
        Route::put('/results/{id}', [QuarterController::class, 'updateResult'])->whereNumber('id');
        Route::delete('/results/{id}', [QuarterController::class, 'deleteResult'])->whereNumber('id');
        Route::get('/forecasts', [QuarterController::class, 'forecasts']);
        Route::post('/forecasts', [QuarterController::class, 'storeForecast']);
        Route::put('/forecasts/{id}', [QuarterController::class, 'updateForecast'])->whereNumber('id');
        Route::post('/forecasts/{id}/carry', [QuarterController::class, 'carryForward'])->whereNumber('id');
        Route::post('/forecasts/{id}/convert', [QuarterController::class, 'convertForecast'])->whereNumber('id');
        Route::delete('/forecasts/{id}', [QuarterController::class, 'deleteForecast'])->whereNumber('id');
        Route::get('/scenarios', [QuarterController::class, 'scenarios']);
        Route::post('/scenarios', [QuarterController::class, 'computeScenario']);
        Route::delete('/scenarios/{id}', [QuarterController::class, 'deleteScenario'])->whereNumber('id');
        Route::get('/analysis/{id}', [QuarterController::class, 'analysis'])->whereNumber('id');
    });

    /*
    | Module 16 — Chính sách tiếp nhận đơn hàng (Nhóm 05)
    */
    Route::prefix('tiep-nhan')->group(function () {
        Route::get('/stats', [IntakeController::class, 'stats']);
        Route::get('/lookups', [IntakeController::class, 'lookups']);
        Route::get('/policies', [IntakeController::class, 'policies']);
        Route::post('/policies', [IntakeController::class, 'storePolicy']);
        Route::put('/policies/{id}', [IntakeController::class, 'updatePolicy'])->whereNumber('id');
        Route::delete('/policies/{id}', [IntakeController::class, 'deletePolicy'])->whereNumber('id');
        Route::get('/cases', [IntakeController::class, 'cases']);
        Route::get('/cases/{id}', [IntakeController::class, 'caseDetail'])->whereNumber('id');
        Route::post('/cases', [IntakeController::class, 'storeCase']);
        Route::put('/cases/{id}', [IntakeController::class, 'updateCase'])->whereNumber('id');
        Route::post('/cases/{id}/submit', [IntakeController::class, 'submitCase'])->whereNumber('id');
        Route::get('/cases/{id}/evaluate', [IntakeController::class, 'evaluateCase'])->whereNumber('id');
        Route::post('/cases/{id}/approve', [IntakeController::class, 'approveCase'])->whereNumber('id');
        Route::post('/cases/{id}/return', [IntakeController::class, 'returnCase'])->whereNumber('id');
        Route::post('/cases/{id}/reject', [IntakeController::class, 'rejectCase'])->whereNumber('id');
        Route::post('/cases/{id}/revise', [IntakeController::class, 'reviseCase'])->whereNumber('id');
        Route::delete('/cases/{id}', [IntakeController::class, 'deleteCase'])->whereNumber('id');
        Route::get('/commitments', [IntakeController::class, 'commitments']);
        Route::post('/commitments', [IntakeController::class, 'storeCommitment']);
        Route::put('/commitments/{id}', [IntakeController::class, 'updateCommitment'])->whereNumber('id');
        Route::post('/commitments/{id}/confirm', [IntakeController::class, 'confirmCommitment'])->whereNumber('id');
        Route::delete('/commitments/{id}', [IntakeController::class, 'deleteCommitment'])->whereNumber('id');
    });

    /*
    | Module 17 — Điều độ sản xuất APS/MES (Nhóm 12 + 13)
    */
    Route::prefix('dieu-do')->group(function () {
        Route::get('/stats', [ApsMesController::class, 'stats']);
        Route::get('/lookups', [ApsMesController::class, 'lookups']);
        Route::get('/routings', [ApsMesController::class, 'routings']);
        Route::post('/routings', [ApsMesController::class, 'storeRouting']);
        Route::put('/routings/{id}', [ApsMesController::class, 'updateRouting'])->whereNumber('id');
        Route::delete('/routings/{id}', [ApsMesController::class, 'deleteRouting'])->whereNumber('id');
        Route::get('/priorities', [ApsMesController::class, 'priorities']);
        Route::post('/priorities', [ApsMesController::class, 'storePriority']);
        Route::put('/priorities/{id}', [ApsMesController::class, 'updatePriority'])->whereNumber('id');
        Route::delete('/priorities/{id}', [ApsMesController::class, 'deletePriority'])->whereNumber('id');
        Route::get('/schedules', [ApsMesController::class, 'schedules']);
        Route::get('/schedules/{id}', [ApsMesController::class, 'scheduleDetail'])->whereNumber('id');
        Route::post('/schedules/generate', [ApsMesController::class, 'generateSchedule']);
        Route::post('/schedules/{id}/submit', [ApsMesController::class, 'submitSchedule'])->whereNumber('id');
        Route::post('/schedules/{id}/approve', [ApsMesController::class, 'approveSchedule'])->whereNumber('id');
        Route::post('/schedules/{id}/revise', [ApsMesController::class, 'reviseSchedule'])->whereNumber('id');
        Route::delete('/schedules/{id}', [ApsMesController::class, 'deleteSchedule'])->whereNumber('id');
        Route::get('/commitments', [ApsMesController::class, 'commitments']);
        Route::post('/commitments', [ApsMesController::class, 'storeCommitment']);
        Route::put('/commitments/{id}', [ApsMesController::class, 'updateCommitment'])->whereNumber('id');
        Route::post('/commitments/{id}/approve', [ApsMesController::class, 'approveCommitment'])->whereNumber('id');
        Route::get('/tasks', [ApsMesController::class, 'tasks']);
        Route::post('/tasks', [ApsMesController::class, 'storeTask']);
        Route::put('/tasks/{id}', [ApsMesController::class, 'updateTask'])->whereNumber('id');
        Route::get('/logs', [ApsMesController::class, 'logs']);
        Route::post('/logs', [ApsMesController::class, 'storeLog']);
        Route::post('/logs/{id}/confirm', [ApsMesController::class, 'confirmLog'])->whereNumber('id');
        Route::post('/logs/{id}/revise', [ApsMesController::class, 'reviseLog'])->whereNumber('id');
        Route::get('/issues', [ApsMesController::class, 'issues']);
        Route::post('/issues', [ApsMesController::class, 'storeIssue']);
        Route::post('/issues/{id}/resolve', [ApsMesController::class, 'resolveIssue'])->whereNumber('id');
        Route::get('/worker-view', [ApsMesController::class, 'workerView']);
    });

    Route::get('/resources/{resource}/meta', [ResourceController::class, 'meta']);
    Route::get('/resources/{resource}/options/{field}', [ResourceController::class, 'options']);
    Route::get('/resources/{resource}/export', [ResourceController::class, 'export']);
    Route::get('/resources/{resource}', [ResourceController::class, 'index']);
    Route::get('/resources/{resource}/{id}', [ResourceController::class, 'show'])->whereNumber('id');
    Route::post('/resources/{resource}', [ResourceController::class, 'store']);
    Route::match(['put', 'patch'], '/resources/{resource}/{id}', [ResourceController::class, 'update'])->whereNumber('id');
    Route::delete('/resources/{resource}/{id}', [ResourceController::class, 'destroy'])->whereNumber('id');
});
