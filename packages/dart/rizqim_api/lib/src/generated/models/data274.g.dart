// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data274.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data274 _$Data274FromJson(Map<String, dynamic> json) => Data274(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data274ToJson(Data274 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
