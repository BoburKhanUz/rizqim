// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data404.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data404 _$Data404FromJson(Map<String, dynamic> json) => Data404(
  requestId: json['request_id'] as String,
  printerId: (json['printer_id'] as num?)?.toInt(),
  targetDevice: json['target_device'] as String?,
);

Map<String, dynamic> _$Data404ToJson(Data404 instance) => <String, dynamic>{
  'request_id': instance.requestId,
  'printer_id': instance.printerId,
  'target_device': instance.targetDevice,
};
