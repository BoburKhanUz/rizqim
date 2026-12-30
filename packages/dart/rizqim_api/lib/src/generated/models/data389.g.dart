// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data389.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data389 _$Data389FromJson(Map<String, dynamic> json) => Data389(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data389ToJson(Data389 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
