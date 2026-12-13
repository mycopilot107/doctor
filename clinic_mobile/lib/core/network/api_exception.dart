/// Error raised by [ApiClient]. Messages are safe to show to the user and
/// never contain tokens, passwords or patient data.
class ApiException implements Exception {
  const ApiException(
    this.message, {
    this.statusCode,
    this.errors,
    this.isNetworkError = false,
  });

  const ApiException.network([
    this.message = 'Cannot reach the server. Check your internet connection.',
  ])  : statusCode = null,
        errors = null,
        isNetworkError = true;

  final String message;
  final int? statusCode;
  final Map<String, dynamic>? errors;

  /// True when the request failed because the device is offline / server is
  /// unreachable (as opposed to the server answering with an error).
  final bool isNetworkError;

  bool get isUnauthorized => statusCode == 401;

  /// First validation message, if the server returned field errors.
  String? get firstFieldError {
    final fieldErrors = errors;
    if (fieldErrors == null) {
      return null;
    }
    for (final value in fieldErrors.values) {
      if (value is List && value.isNotEmpty) {
        return value.first.toString();
      }
      if (value is String && value.isNotEmpty) {
        return value;
      }
    }
    return null;
  }

  @override
  String toString() => message;
}

/// Converts any thrown object to a user-friendly message.
String errorMessage(Object error) {
  if (error is ApiException) {
    return error.firstFieldError ?? error.message;
  }
  return 'Something went wrong. Please try again.';
}
