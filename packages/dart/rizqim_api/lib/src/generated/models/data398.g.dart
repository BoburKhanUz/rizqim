// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data398.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data398 _$Data398FromJson(Map<String, dynamic> json) => Data398(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data398ToJson(Data398 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
