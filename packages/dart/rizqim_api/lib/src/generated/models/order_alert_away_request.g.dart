// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'order_alert_away_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

OrderAlertAwayRequest _$OrderAlertAwayRequestFromJson(
  Map<String, dynamic> json,
) => OrderAlertAwayRequest(
  minutes: (json['minutes'] as num?)?.toInt(),
  until: json['until'] == null ? null : DateTime.parse(json['until'] as String),
);

Map<String, dynamic> _$OrderAlertAwayRequestToJson(
  OrderAlertAwayRequest instance,
) => <String, dynamic>{
  'minutes': instance.minutes,
  'until': instance.until?.toIso8601String(),
};
