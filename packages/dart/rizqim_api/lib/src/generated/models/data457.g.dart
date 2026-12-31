// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data457.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data457 _$Data457FromJson(Map<String, dynamic> json) => Data457(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data457ToJson(Data457 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
