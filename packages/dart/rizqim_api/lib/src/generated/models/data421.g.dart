// GENERATED CODE - DO NOT MODIFY BY HAND

part of 'data421.dart';

// **************************************************************************
// JsonSerializableGenerator
// **************************************************************************

Data421 _$Data421FromJson(Map<String, dynamic> json) => Data421(
  accounts: (json['accounts'] as List<dynamic>)
      .map((e) => Accounts2.fromJson(e as Map<String, dynamic>))
      .toList(),
  meta: Meta7.fromJson(json['meta'] as Map<String, dynamic>),
);

Map<String, dynamic> _$Data421ToJson(Data421 instance) => <String, dynamic>{
  'accounts': instance.accounts,
  'meta': instance.meta,
};
