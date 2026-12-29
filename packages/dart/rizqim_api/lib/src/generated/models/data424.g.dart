// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data424.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data424 _$Data424FromJson(Map<String, dynamic> json) => Data424(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data424ToJson(Data424 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
