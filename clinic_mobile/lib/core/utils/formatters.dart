import 'package:intl/intl.dart';

String formatDate(String? iso) {
  if (iso == null || iso.isEmpty) {
    return '-';
  }
  final parsed = DateTime.tryParse(iso);
  return parsed == null ? iso : DateFormat('dd MMM yyyy').format(parsed.toLocal());
}

String formatDateTime(String? iso) {
  if (iso == null || iso.isEmpty) {
    return '-';
  }
  final parsed = DateTime.tryParse(iso);
  return parsed == null ? iso : DateFormat('dd MMM yyyy, hh:mm a').format(parsed.toLocal());
}

String formatDateTimeValue(DateTime value) => DateFormat('dd MMM, hh:mm a').format(value.toLocal());

String formatMoney(num? value) {
  if (value == null) {
    return '-';
  }
  return NumberFormat.currency(symbol: '₹', decimalDigits: value % 1 == 0 ? 0 : 2).format(value);
}

String formatApiTime(String? value) => (value == null || value.isEmpty) ? 'Walk-in' : value;

String weekdayLabel(String key) {
  const labels = {
    'mon': 'Monday',
    'tue': 'Tuesday',
    'wed': 'Wednesday',
    'thu': 'Thursday',
    'fri': 'Friday',
    'sat': 'Saturday',
    'sun': 'Sunday',
  };
  return labels[key.toLowerCase()] ?? key;
}

String initials(String name) {
  final parts = name.trim().split(RegExp(r'\s+')).where((part) => part.isNotEmpty).toList();
  if (parts.isEmpty) {
    return '?';
  }
  if (parts.length == 1) {
    return parts.first.substring(0, 1).toUpperCase();
  }
  return (parts.first.substring(0, 1) + parts.last.substring(0, 1)).toUpperCase();
}
