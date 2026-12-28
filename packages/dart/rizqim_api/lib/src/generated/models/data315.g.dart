// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data315.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data315 _$Data315FromJson(Map<String, dynamic> json) => Data315(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data315ToJson(Data315 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
