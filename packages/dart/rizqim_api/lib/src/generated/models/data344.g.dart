// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data344.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data344 _$Data344FromJson(Map<String, dynamic> json) => Data344(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data344ToJson(Data344 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
