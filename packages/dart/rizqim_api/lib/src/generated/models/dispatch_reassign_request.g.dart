// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'dispatch_reassign_request.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

DispatchReassignRequest _$DispatchReassignRequestFromJson(
  Map<String, dynamic> json,
) => DispatchReassignRequest(
  courierId: (json['courier_id'] as num).toInt(),
  version: (json['version'] as num?)?.toInt(),
);

Map<String, dynamic> _$DispatchReassignRequestToJson(
  DispatchReassignRequest instance,
) => <String, dynamic>{
  'courier_id': instance.courierId,
  'version': instance.version,
};
