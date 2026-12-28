// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data317.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data317 _$Data317FromJson(Map<String, dynamic> json) => Data317(
  replayed: json['replayed'] as bool,
  count: Count.fromJson(json['count'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data317ToJson(Data317 instance) => <String, dynamic>{
  'replayed': instance.replayed,
  'count': instance.count,
};
