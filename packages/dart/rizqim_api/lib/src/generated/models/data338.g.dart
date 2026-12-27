// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data338.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data338 _$Data338FromJson(Map<String, dynamic> json) => Data338(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data338ToJson(Data338 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
