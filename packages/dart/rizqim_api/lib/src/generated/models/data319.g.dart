// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data319.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data319 _$Data319FromJson(Map<String, dynamic> json) => Data319(
  replayed: json['replayed'] as bool,
  writeoff: Writeoff.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data319ToJson(Data319 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'writeoff': instance.writeoff,
};
