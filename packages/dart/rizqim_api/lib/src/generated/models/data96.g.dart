// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data96.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data96 _$Data96FromJson(Map<String, dynamic> json) => Data96(
  writeOff: WriteOff.fromJson(json['write_off'] as Map<String, dynamic>),
  batch: Batch.fromJson(json['batch'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data96ToJson(Data96 instance) => <String, dynamic>{
  'write_off': instance.writeOff,
  'batch': instance.batch,
};
