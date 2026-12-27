// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

part 'v1_orders_uuid_complete_request_body.g.dart';

@JsonSerializable()
class V1OrdersUuidCompleteRequestBody {
  const V1OrdersUuidCompleteRequestBody({this.code});

  factory V1OrdersUuidCompleteRequestBody.fromJson(Map<String, Object?> json) =>
      _$V1OrdersUuidCompleteRequestBodyFromJson(json);

  final String? code;

  Map<String, Object?> toJson() =>
      _$V1OrdersUuidCompleteRequestBodyToJson(this);
}
