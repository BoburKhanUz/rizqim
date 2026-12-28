// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data42.dart';

part 'post_v1_dispatch_cash_courier_id_receive_response.g.dart';

@JsonSerializable()
class PostV1DispatchCashCourierIdReceiveResponse {
  const PostV1DispatchCashCourierIdReceiveResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PostV1DispatchCashCourierIdReceiveResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PostV1DispatchCashCourierIdReceiveResponseFromJson(json);

  final bool success;
  final String message;
  final Data42 data;

  Map<String, Object?> toJson() =>
      _$PostV1DispatchCashCourierIdReceiveResponseToJson(this);
}
