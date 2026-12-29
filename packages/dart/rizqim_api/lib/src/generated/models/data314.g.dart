// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data314.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data314 _$Data314FromJson(Map<String, dynamic> json) => Data314(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data314ToJson(Data314 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
