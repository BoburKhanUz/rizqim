// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data475.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data475 _$Data475FromJson(Map<String, dynamic> json) => Data475(
  created: (json['created'] as num).toInt(),
  members: (json['members'] as List<dynamic>)
      .map((e) => Members2.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data475ToJson(Data475 instance) => <String, dynamic>{
  'created': instance.created,
  'members': instance.members,
};
