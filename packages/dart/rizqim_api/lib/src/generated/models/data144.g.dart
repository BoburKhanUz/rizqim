// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data144.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data144 _$Data144FromJson(Map<String, dynamic> json) => Data144(
  packages: (json['packages'] as List<dynamic>)
      .map((e) => Packages.fromJson(e as Map<String, dynamic>))
      .toList(),
);

Map<String, dynamic> _$Data144ToJson(Data144 instance) => <String, dynamic>{
  'packages': instance.packages,
};
