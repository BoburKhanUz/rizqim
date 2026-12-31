// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data337.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data337 _$Data337FromJson(Map<String, dynamic> json) => Data337(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data337ToJson(Data337 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
