<?php

namespace App\Support;

enum ApiErrorCode: string
{
    case Validation = 'VALIDATION_ERROR';
    case AuthenticationRequired = 'AUTHENTICATION_REQUIRED';
    case InvalidCredentials = 'INVALID_CREDENTIALS';
    case ResourceNotFound = 'RESOURCE_NOT_FOUND';
    case Internal = 'INTERNAL_ERROR';
    case ServiceUnavailable = 'SERVICE_UNAVAILABLE';
    case CategorySystemProtected = 'CATEGORY_SYSTEM_PROTECTED';
    case CategoryStatusChangeNotAllowed = 'CATEGORY_STATUS_CHANGE_NOT_ALLOWED';
    case CategoryDestinationInvalid = 'CATEGORY_DESTINATION_INVALID';
    case CategoryDestinationSameAsSource = 'CATEGORY_DESTINATION_SAME_AS_SOURCE';
    case CategoryHasFinishedActivities = 'CATEGORY_HAS_FINISHED_ACTIVITIES';
    case ActivityCategoryInvalid = 'ACTIVITY_CATEGORY_INVALID';
    case ActivityDueDateInvalid = 'ACTIVITY_DUE_DATE_INVALID';
    case ActivityCategoryChangeNotAllowed = 'ACTIVITY_CATEGORY_CHANGE_NOT_ALLOWED';
    case ActivityNotCompletable = 'ACTIVITY_NOT_COMPLETABLE';
    case ExecutionInvalidDate = 'EXECUTION_INVALID_DATE';
    case ExecutionInFuture = 'EXECUTION_IN_FUTURE';
    case ExecutionOutsideActivityPeriod = 'EXECUTION_OUTSIDE_ACTIVITY_PERIOD';
    case ExecutionActivityNotEligible = 'EXECUTION_ACTIVITY_NOT_ELIGIBLE';
    case ExecutionDeleteNotAllowed = 'EXECUTION_DELETE_NOT_ALLOWED';
    case ExecutionMonthlyLimitReached = 'EXECUTION_MONTHLY_LIMIT_REACHED';
}
