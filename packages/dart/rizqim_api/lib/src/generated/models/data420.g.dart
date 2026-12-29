// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data420.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data420 _$Data420FromJson(Map<String, dynamic> json) => Data420(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data420ToJson(Data420 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
