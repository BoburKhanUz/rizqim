// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data346.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data346 _$Data346FromJson(Map<String, dynamic> json) => Data346(
  replayed: json['replayed'] as bool,
  writeoff: Writeoff.fromJson(json['writeoff'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data346ToJson(Data346 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'writeoff': instance.writeoff,
};
