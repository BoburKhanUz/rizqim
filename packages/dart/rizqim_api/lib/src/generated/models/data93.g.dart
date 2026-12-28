// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data93.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data93 _$Data93FromJson(Map<String, dynamic> json) => Data93(
  writeOff: WriteOff.fromJson(json['write_off'] as Map<String, dynamic>),
  batch: Batch.fromJson(json['batch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data93ToJson(Data93 instance) => <String, dynamic>{
  'write_off': instance.writeOff,
  'batch': instance.batch,
};
