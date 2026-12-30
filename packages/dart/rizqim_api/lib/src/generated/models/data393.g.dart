// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data393.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data393 _$Data393FromJson(Map<String, dynamic> json) => Data393(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data393ToJson(Data393 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
