import 'json_utils.dart';

class Clinic {
  const Clinic({
    required this.id,
    required this.name,
    this.slug,
    this.status,
    this.phone,
    this.address,
    this.timings = const {},
    this.defaultConsultationFee,
    this.logoUrl,
  });

  final int id;
  final String name;
  final String? slug;
  final String? status;
  final String? phone;
  final String? address;

  /// Weekday key (`mon`..`sun`) to a printable value.
  final Map<String, String> timings;
  final double? defaultConsultationFee;
  final String? logoUrl;

  factory Clinic.fromJson(Map<String, dynamic> json) {
    return Clinic(
      id: asInt(json['id']) ?? 0,
      name: asString(json['name']) ?? 'Clinic',
      slug: asString(json['slug']),
      status: asString(json['status']),
      phone: asString(json['phone']),
      address: asString(json['address']),
      timings: _parseTimings(json['timings']),
      defaultConsultationFee: asDouble(json['default_consultation_fee']),
      logoUrl: asString(json['logo_url']),
    );
  }

  /// Timings are stored as free-form JSON; render whatever shape arrives.
  static Map<String, String> _parseTimings(dynamic raw) {
    if (raw is! Map) {
      return {};
    }
    final result = <String, String>{};
    raw.forEach((key, value) {
      final text = _describe(value);
      if (text != null) {
        result['$key'] = text;
      }
    });
    return result;
  }

  static String? _describe(dynamic value) {
    if (value == null) {
      return null;
    }
    if (value is String) {
      return value.isEmpty ? null : value;
    }
    if (value is List) {
      final parts = value.map(_describe).whereType<String>().toList();
      return parts.isEmpty ? null : parts.join(', ');
    }
    if (value is Map) {
      if (value['closed'] == true || value['is_closed'] == true || value['enabled'] == false) {
        return 'Closed';
      }
      final open = value['open'] ?? value['start'] ?? value['from'];
      final close = value['close'] ?? value['end'] ?? value['to'];
      if (open != null && close != null) {
        return '$open - $close';
      }
      final parts = value.values.map(_describe).whereType<String>().toList();
      return parts.isEmpty ? null : parts.join(' ');
    }
    return value.toString();
  }
}
