// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data409.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data409 _$Data409FromJson(Map<String, dynamic> json) => Data409(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data409ToJson(Data409 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
