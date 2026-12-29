// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data21.dart';

part 'get_v1_courier_me_response.g.dart';

@JsonSerializable()
class GetV1CourierMeResponse {
  const GetV1CourierMeResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1CourierMeResponse.fromJson(Map<String, Object?> json) =>
      _$GetV1CourierMeResponseFromJson(json);

  final bool success;
  final String message;
  final Data21 data;

  Map<String, Object?> toJson() => _$GetV1CourierMeResponseToJson(this);
}
