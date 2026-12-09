import 'package:dio/dio.dart';

Map<String, dynamic> dataMap(Response<Map<String, dynamic>> response) {
  final data = response.data?['data'];
  if (data is! Map<String, dynamic>) {
    throw const FormatException('Falta data');
  }
  return data;
}

List<Map<String, dynamic>> dataList(Response<Map<String, dynamic>> response) {
  final data = response.data?['data'];
  if (data is! List) {
    throw const FormatException('Falta lista');
  }
  return data.whereType<Map<String, dynamic>>().toList(growable: false);
}
