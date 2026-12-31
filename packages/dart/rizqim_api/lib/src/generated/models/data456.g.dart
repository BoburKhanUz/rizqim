// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data456.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data456 _$Data456FromJson(Map<String, dynamic> json) => Data456(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data456ToJson(Data456 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
