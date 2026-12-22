// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data298.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data298 _$Data298FromJson(Map<String, dynamic> json) => Data298(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data298ToJson(Data298 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
