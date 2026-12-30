// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data78.dart';

part 'get_v1_me_order_alert_subscriptions_response.g.dart';

@JsonSerializable()
class GetV1MeOrderAlertSubscriptionsResponse {
  const GetV1MeOrderAlertSubscriptionsResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory GetV1MeOrderAlertSubscriptionsResponse.fromJson(
    Map<String, Object?> json,
  ) => _$GetV1MeOrderAlertSubscriptionsResponseFromJson(json);

  final bool success;
  final String message;
  final Data78 data;

  Map<String, Object?> toJson() =>
      _$GetV1MeOrderAlertSubscriptionsResponseToJson(this);
}
