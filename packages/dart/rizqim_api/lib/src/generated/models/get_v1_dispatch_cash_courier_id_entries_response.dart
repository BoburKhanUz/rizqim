// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data38.dart';

part 'get_v1_dispatch_cash_courier_id_entries_response.g.dart';

@JsonSerializable()
class GetV1DispatchCashCourierIdEntriesResponse {
  const GetV1DispatchCashCourierIdEntriesResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1DispatchCashCourierIdEntriesResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1DispatchCashCourierIdEntriesResponseFromJson(json);

  final bool success;
  final String message;
  final Data38 data;

  Map<String, Object?> toJson() =>
      _$GetV1DispatchCashCourierIdEntriesResponseToJson(this);
}
