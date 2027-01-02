// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data465.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data465 _$Data465FromJson(Map<String, dynamic> json) => Data465(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data465ToJson(Data465 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
