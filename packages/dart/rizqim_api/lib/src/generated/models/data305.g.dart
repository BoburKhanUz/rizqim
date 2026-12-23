// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data305.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data305 _$Data305FromJson(Map<String, dynamic> json) => Data305(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data305ToJson(Data305 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
