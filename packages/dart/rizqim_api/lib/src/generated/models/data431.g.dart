// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data431.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data431 _$Data431FromJson(Map<String, dynamic> json) => Data431(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data431ToJson(Data431 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
