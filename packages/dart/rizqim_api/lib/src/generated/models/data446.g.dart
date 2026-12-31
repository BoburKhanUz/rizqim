// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data446.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data446 _$Data446FromJson(Map<String, dynamic> json) => Data446(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data446ToJson(Data446 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
