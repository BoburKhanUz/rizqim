// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data363.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data363 _$Data363FromJson(Map<String, dynamic> json) => Data363(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data363ToJson(Data363 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
