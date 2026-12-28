// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data401.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data401 _$Data401FromJson(Map<String, dynamic> json) => Data401(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data401ToJson(Data401 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
