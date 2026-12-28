// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data361.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data361 _$Data361FromJson(Map<String, dynamic> json) => Data361(
  staff: (json['staff'] as List<dynamic>)
      .map((e) => Staff10.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data361ToJson(Data361 instance) => <String, dynamic>{
  'staff': instance.staff,
};
