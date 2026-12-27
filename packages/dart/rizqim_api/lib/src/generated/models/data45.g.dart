// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data45.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data45 _$Data45FromJson(Map<String, dynamic> json) => Data45(
  writeOff: WriteOff.fromJson(json['write_off'] as Map<String, dynamic>),
  batch: Batch.fromJson(json['batch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data45ToJson(Data45 instance) => <String, dynamic>{
  'write_off': instance.writeOff,
  'batch': instance.batch,
};
