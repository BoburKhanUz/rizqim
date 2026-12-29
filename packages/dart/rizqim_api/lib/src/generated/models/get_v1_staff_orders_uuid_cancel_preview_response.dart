// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data526.dart';

part 'get_v1_staff_orders_uuid_cancel_preview_response.g.dart';

@JsonSerializable()
class GetV1StaffOrdersUuidCancelPreviewResponse {
  const GetV1StaffOrdersUuidCancelPreviewResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1StaffOrdersUuidCancelPreviewResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1StaffOrdersUuidCancelPreviewResponseFromJson(json);

  final bool success;
  final String message;
  final Data526 data;

  Map<String, Object?> toJson() =>
      _$GetV1StaffOrdersUuidCancelPreviewResponseToJson(this);
}
