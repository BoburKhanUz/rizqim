// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data408.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data408 _$Data408FromJson(Map<String, dynamic> json) => Data408(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff11.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data408ToJson(Data408 instance) => <String, dynamic>{
  'staff': instance.staff,
};
