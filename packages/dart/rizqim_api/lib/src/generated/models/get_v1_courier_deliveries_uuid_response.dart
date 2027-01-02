// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data37.dart';

part 'get_v1_courier_deliveries_uuid_response.g.dart';

@JsonSerializable()
class GetV1CourierDeliveriesUuidResponse {
  const GetV1CourierDeliveriesUuidResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1CourierDeliveriesUuidResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1CourierDeliveriesUuidResponseFromJson(json);

  final bool success;
  final String message;
  final Data37 data;

  Map<String, Object?> toJson() =>
      _$GetV1CourierDeliveriesUuidResponseToJson(this);
}
