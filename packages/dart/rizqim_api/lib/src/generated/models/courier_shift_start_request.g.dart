// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'courier_shift_start_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

CourierShiftStartRequest _$CourierShiftStartRequestFromJson(
  Map<String, dynamic> json,
) => CourierShiftStartRequest(
  deviceUuid: json['device_uuid'] as String,
  takeover: json['takeover'] as bool?,
  notificationsEnabled: json['notifications_enabled'] as bool?,
  locationEnabled: json['location_enabled'] as bool?,
  lat: json['lat'] as num?,
  lng: json['lng'] as num?,
);

Map<String, dynamic> _$CourierShiftStartRequestToJson(
  CourierShiftStartRequest instance,
) => <String, dynamic>{
  'device_uuid': instance.deviceUuid,
  'takeover': instance.takeover,
  'notifications_enabled': instance.notificationsEnabled,
  'location_enabled': instance.locationEnabled,
  'lat': instance.lat,
  'lng': instance.lng,
};
