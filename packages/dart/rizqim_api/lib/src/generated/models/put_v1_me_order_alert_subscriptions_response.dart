// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data69.dart';

part 'put_v1_me_order_alert_subscriptions_response.g.dart';

@JsonSerializable()
class PutV1MeOrderAlertSubscriptionsResponse {
  const PutV1MeOrderAlertSubscriptionsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1MeOrderAlertSubscriptionsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$PutV1MeOrderAlertSubscriptionsResponseFromJson(json);

  final bool success;
  final String message;
  final Data69 data;

  Map<String, Object?> toJson() =>
      _$PutV1MeOrderAlertSubscriptionsResponseToJson(this);
}
