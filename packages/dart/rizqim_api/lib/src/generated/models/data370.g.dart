// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data370.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data370 _$Data370FromJson(Map<String, dynamic> json) => Data370(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data370ToJson(Data370 instance) => <String, dynamic>{
  'staff': instance.staff,
};
