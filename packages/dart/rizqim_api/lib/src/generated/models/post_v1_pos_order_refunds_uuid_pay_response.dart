// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data475.dart';

part 'post_v1_pos_order_refunds_uuid_pay_response.g.dart';

@JsonSerializable()
class PostV1PosOrderRefundsUuidPayResponse {
  const PostV1PosOrderRefundsUuidPayResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1PosOrderRefundsUuidPayResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1PosOrderRefundsUuidPayResponseFromJson(json);

  final bool success;
  final String message;
  final Data475 data;

  Map<String, Object?> toJson() =>
      _$PostV1PosOrderRefundsUuidPayResponseToJson(this);
}
