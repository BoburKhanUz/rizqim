// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data33.dart';

part 'get_v1_checkout_attempts_key_response.g.dart';

@JsonSerializable()
class GetV1CheckoutAttemptsKeyResponse {
  const GetV1CheckoutAttemptsKeyResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1CheckoutAttemptsKeyResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1CheckoutAttemptsKeyResponseFromJson(json);

  final bool success;
  final String message;
  final Data33 data;

  Map<String, Object?> toJson() =>
      _$GetV1CheckoutAttemptsKeyResponseToJson(this);
}
