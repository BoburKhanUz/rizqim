// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data337.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data337 _$Data337FromJson(Map<String, dynamic> json) => Data337(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data337ToJson(Data337 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
