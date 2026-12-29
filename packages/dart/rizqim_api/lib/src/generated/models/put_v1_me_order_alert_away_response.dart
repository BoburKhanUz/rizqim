// coverage:ignore-file
// GENERATED CODE - DO NOT MODIFY BY HAND
// ignore_for_file: type=lint, unused_import, invalid_annotation_target, unnecessary_import

import 'package:json_annotation/json_annotation.dart';

import 'data65.dart';

part 'put_v1_me_order_alert_away_response.g.dart';

@JsonSerializable()
class PutV1MeOrderAlertAwayResponse {
  const PutV1MeOrderAlertAwayResponse({
    required this.success,
    required this.message,
    required this.data,
  });

  factory PutV1MeOrderAlertAwayResponse.fromJson(Map<String, Object?> json) =>
      _$PutV1MeOrderAlertAwayResponseFromJson(json);

  final bool success;
  final String message;
  final Data65 data;

  Map<String, Object?> toJson() => _$PutV1MeOrderAlertAwayResponseToJson(this);
}
