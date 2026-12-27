// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_pickup_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchPickupRequest _$DispatchPickupRequestFromJson(
  Map<String, dynamic> json,
) => DispatchPickupRequest(
  overrideLimit: json['override_limit'] as bool?,
  version: (json['version'] as num?)?.toInt(),
);

Map<String, dynamic> _$DispatchPickupRequestToJson(
  DispatchPickupRequest instance,
) => <String, dynamic>{
  'override_limit': instance.overrideLimit,
  'version': instance.version,
};
