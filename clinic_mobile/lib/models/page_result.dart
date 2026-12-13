import 'json_utils.dart';

class PageResult<T> {
  const PageResult({required this.items, this.currentPage = 1, this.lastPage = 1});

  final List<T> items;
  final int currentPage;
  final int lastPage;

  bool get hasMore => currentPage < lastPage;

  /// Parses a Laravel paginated resource collection.
  static PageResult<T> parse<T>(
    Map<String, dynamic> body,
    T Function(Map<String, dynamic>) fromJson,
  ) {
    final meta = asMap(body['meta']);
    return PageResult<T>(
      items: asMapList(body['data']).map(fromJson).toList(),
      currentPage: asInt(meta['current_page']) ?? 1,
      lastPage: asInt(meta['last_page']) ?? 1,
    );
  }
}
