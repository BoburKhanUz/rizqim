// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data92.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data92 _$Data92FromJson(Map<String, dynamic> json) => Data92(
  writeOff: WriteOff.fromJson(json['write_off'] as Map<String, dynamic>),
  batch: Batch.fromJson(json['batch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data92ToJson(Data92 instance) => <String, dynamic>{
  'write_off': instance.writeOff,
  'batch': instance.batch,
};
