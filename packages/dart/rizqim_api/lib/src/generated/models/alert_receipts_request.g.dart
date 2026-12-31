// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'alert_receipts_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

AlertReceiptsRequest _$AlertReceiptsRequestFromJson(
  Map<String, dynamic> json,
) => AlertReceiptsRequest(
  deviceUuid: json['device_uuid'] as String,
  channelEnabled: json['channel_enabled'] as bool,
  items: (json['items'] as List<dynamic>)
      .map((e) => Items107.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$AlertReceiptsRequestToJson(
  AlertReceiptsRequest instance,
) => <String, dynamic>{
  'device_uuid': instance.deviceUuid,
  'channel_enabled': instance.channelEnabled,
  'items': instance.items,
};
