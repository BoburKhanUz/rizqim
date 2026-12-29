// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data369.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data369 _$Data369FromJson(Map<String, dynamic> json) => Data369(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data369ToJson(Data369 instance) => <String, dynamic>{
  'staff': instance.staff,
};
