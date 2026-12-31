// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data357.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data357 _$Data357FromJson(Map<String, dynamic> json) => Data357(
  replayed: json['replayed'] as bool,
  writeoff: Writeoff.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data357ToJson(Data357 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'writeoff': instance.writeoff,
};
