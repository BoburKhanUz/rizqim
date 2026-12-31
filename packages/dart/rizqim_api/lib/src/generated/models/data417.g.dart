// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data417.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data417 _$Data417FromJson(Map<String, dynamic> json) => Data417(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data417ToJson(Data417 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
