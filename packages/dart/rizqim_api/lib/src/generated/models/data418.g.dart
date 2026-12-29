// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data418.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data418 _$Data418FromJson(Map<String, dynamic> json) => Data418(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data418ToJson(Data418 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
